<?php

namespace Tests\Feature;

use App\Models\Analytics;
use App\Models\Design;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AnalyticsRepository;
use App\Support\StorefrontVisitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrafficAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_visits_opens_and_clicks_count_events_separately_from_people(): void
    {
        $this->withSession(['storefront_visitor' => (string) Str::uuid()]);
        foreach (['page_view', 'pricing_open', 'order_click'] as $event) {
            for ($i = 0; $i < 2; $i++) {
                $this->postJson('/track', ['event' => $event, 'source' => $event === 'order_click' ? 'pricing' : null])->assertNoContent();
            }
        }
        $this->assertDatabaseCount('analytics', 6);
        $traffic = app(AnalyticsRepository::class)->getTrafficStats('today');
        foreach (['visitors', 'pricingVisitors', 'whatsappVisitors'] as $key) {
            $this->assertSame(1, $traffic[$key]);
        }
        foreach (['pageViews', 'pricingOpens', 'whatsappClicks'] as $key) {
            $this->assertSame(2, $traffic[$key]);
        }
        $this->assertSame(2, $traffic['sources'][0]['clicks']);
        $this->postJson('/track', ['event' => 'unexpected'])->assertUnprocessable();
        $this->postJson('/track', ['event' => 'order_click', 'source' => '<script>'])->assertUnprocessable();
    }

    public function test_background_tracking_and_design_impressions_do_not_inflate_counts(): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $design = Design::create(['title' => 'كارت', 'is_active' => true]);
        foreach (range(1, 3) as $i) {
            $this->postJson('/track', ['event' => 'heartbeat'])->assertNoContent();
            $this->postJson('/track', ['event' => 'design_view', 'value' => (string) $design->id])->assertNoContent();
        }
        $this->assertDatabaseCount('analytics', 2);
        $this->assertSame(1, $design->fresh()->views);
        $traffic = app(AnalyticsRepository::class)->getTrafficStats('today');
        $this->assertSame(0, $traffic['pageViews']);
        $this->assertSame(0, $traffic['whatsappClicks']);
    }

    public function test_anonymous_browser_id_survives_a_new_session_without_making_public_html_private(): void
    {
        $response = $this->getJson('/storefront/session')->assertOk()->assertCookie(StorefrontVisitor::COOKIE);
        $visitor = $response->getCookie(StorefrontVisitor::COOKIE)->getValue();
        $this->assertTrue(Str::isUuid($visitor));
        $this->assertTrue($response->getCookie(StorefrontVisitor::COOKIE)->isHttpOnly());
        $this->withCredentials()->withCookie(StorefrontVisitor::COOKIE, $visitor)
            ->withSession(['storefront_visitor' => (string) Str::uuid()])
            ->postJson('/track', ['event' => 'page_view'])->assertNoContent();
        $this->assertDatabaseHas('analytics', ['event' => 'page_view', 'visitor_id' => $visitor]);
        $home = $this->get('/')->assertOk();
        $this->assertEmpty($home->headers->getCookies());
        $this->assertStringContainsString('public', $home->headers->get('Cache-Control'));
    }

    public function test_periods_and_daily_counts_use_cairo_midnight_and_keep_legacy_history(): void
    {
        $this->travelTo(now()->setDateTime(2026, 12, 3, 12, 0, 0));
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $c = (string) Str::uuid();
        $this->record('page_view', null, 'legacy', '2026-11-01 10:00:00');
        $this->record('order_click', null, 'legacy', '2026-11-01 10:01:00');
        $this->record('page_view', $c, 'c', '2026-11-26 22:00:00');
        $this->record('page_view', $a, 'a', '2026-12-02 21:59:59');
        $this->record('page_view', $a, 'a', '2026-12-02 22:00:00');
        $this->record('page_view', $a, 'a-new-session', '2026-12-03 08:00:00');
        $this->record('page_view', $b, 'b', '2026-12-03 09:00:00');
        foreach (['pricing_open', 'pricing_open', 'order_click', 'order_click'] as $event) {
            $this->record($event, $a, 'a', '2026-12-03 09:01:00', 'pricing');
        }
        $this->record('order_click', $b, 'b', '2026-12-03 09:02:00', 'design');
        $this->record('page_view', (string) Str::uuid(), 'future', '2026-12-04 09:00:00');

        $repo = app(AnalyticsRepository::class);
        $today = $repo->getTrafficStats('today');
        $this->assertSame(2, $today['visitors']);
        $this->assertSame(3, $today['pageViews']);
        $this->assertSame(1, $today['pricingVisitors']);
        $this->assertSame(2, $today['pricingOpens']);
        $this->assertSame(2, $today['whatsappVisitors']);
        $this->assertSame(3, $today['whatsappClicks']);
        $this->assertSame(2, $today['daily'][0]['visitors']);
        $this->assertSame('2026-12-03', $today['daily'][0]['date']);
        $week = $repo->getTrafficStats('7d');
        $this->assertSame(3, $week['visitors']);
        $this->assertSame(5, $week['pageViews']);
        $this->assertCount(7, $week['daily']);
        $this->assertSame(1, $week['daily'][0]['visitors']);
        $all = $repo->getTrafficStats('all');
        $this->assertSame(4, $all['visitors']);
        $this->assertSame(6, $all['pageViews']);
        $this->assertSame(4, $all['whatsappClicks']);
        $this->assertCount(30, $all['daily']);
        $this->assertSame(1, $all['sources'][5]['clicks']);
    }

    public function test_dashboard_filters_render_real_counts_and_are_private_and_admin_only(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['role_id' => null, 'is_active' => true]))->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        foreach (['today', '7d', '30d', 'all'] as $period) {
            $response = $this->get('/admin/analytics?period='.$period)->assertOk()->assertSee('فتحوا حاسبة الأسعار')->assertSee('ضغطوا على واتساب')
                ->assertViewHas('traffic', fn ($traffic) => $traffic['period'] === $period && $traffic['visitors'] === 0);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->getJson('/admin/analytics?period=unknown')->assertUnprocessable();
    }

    private function record(string $event, ?string $visitor, string $session, string $at, ?string $source = null): void
    {
        Analytics::forceCreate(['event' => $event, 'visitor_id' => $visitor, 'session_id' => $session, 'source' => $source, 'created_at' => $at, 'updated_at' => $at]);
    }
}
