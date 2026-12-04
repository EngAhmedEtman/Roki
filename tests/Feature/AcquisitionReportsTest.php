<?php

namespace Tests\Feature;

use App\Models\Analytics;
use App\Models\AnalyticsVisit;
use App\Models\Design;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AnalyticsRepository;
use App\Support\StorefrontVisitor;
use App\Support\VisitContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AcquisitionReportsTest extends TestCase
{
    use RefreshDatabase;

    private function browser(): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40))
            ->withCookie(StorefrontVisitor::COOKIE, (string) Str::uuid());
    }

    private function visit(array $tags = []): string
    {
        return $this->getJson('/storefront/session?'.http_build_query($tags))->assertOk()->json('visit_id');
    }

    private function event(string $visit, string $event, array $extra = []): void
    {
        $this->postJson('/track', ['event' => $event, 'visit_id' => $visit] + $extra)->assertNoContent();
    }

    public function test_device_detection_keeps_phones_tablets_desktops_and_unknowns_distinct(): void
    {
        $cases = [
            ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) AppleWebKit Version/18.0 Mobile Safari/604.1', false, 'mobile', 'iOS', 'Safari'],
            ['Mozilla/5.0 (Linux; Android 15; Pixel) Chrome/132.0 Mobile Safari/537.36', false, 'mobile', 'Android', 'Chrome'],
            ['Mozilla/5.0 (Linux; Android 15; Tablet) Chrome/132.0 Safari/537.36', false, 'tablet', 'Android', 'Chrome'],
            ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/132.0 Safari/537.36 Edg/132.0', false, 'desktop', 'Windows', 'Edge'],
            ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) Version/18.0 Safari/605.1', true, 'tablet', 'iOS', 'Safari'],
            ['', false, 'unknown', 'unknown', 'unknown'],
        ];
        foreach ($cases as [$agent, $touch, $device, $os, $browser]) {
            $this->assertSame(['device_type' => $device, 'operating_system' => $os, 'browser' => $browser], VisitContext::device($agent, $touch));
        }
    }

    public function test_reload_retains_attribution_but_a_different_campaign_or_inactivity_starts_a_visit(): void
    {
        $this->browser();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Mobile Safari/605.1');
        $tags = ['utm_source' => 'instagram', 'utm_medium' => 'paid_social', 'utm_campaign' => 'engagement', 'utm_content' => 'video_a'];
        $first = $this->visit($tags);
        $this->assertSame($first, $this->visit($tags));
        $this->assertSame($first, $this->visit(['referrer_host' => parse_url(config('app.url'), PHP_URL_HOST)]));
        $row = AnalyticsVisit::findOrFail($first);
        $this->assertSame('instagram', $row->acquisition_source);
        $this->assertSame('mobile', $row->device_type);
        $this->assertTrue($row->is_new_visitor);
        $second = $this->visit($tags + ['unused' => 'ignored']);
        $this->assertSame($first, $second);
        $second = $this->visit(array_replace($tags, ['utm_content' => 'video_b']));
        $this->assertNotSame($first, $second);
        $this->assertFalse(AnalyticsVisit::findOrFail($second)->is_new_visitor);
        $this->travel(31)->minutes();
        $this->assertNotSame($second, $this->visit());
    }

    public function test_referrers_use_real_domain_boundaries_and_missing_sources_stay_unknown(): void
    {
        $this->browser();
        $id = $this->visit(['referrer_host' => 'l.facebook.com']);
        $this->assertSame('facebook', AnalyticsVisit::findOrFail($id)->acquisition_source);
        $id = $this->visit(['referrer_host' => 'facebook.com.example.org']);
        $this->assertSame('facebook.com.example.org', AnalyticsVisit::findOrFail($id)->acquisition_source);
        $this->browser();
        $id = $this->visit();
        $this->assertSame('direct_unknown', AnalyticsVisit::findOrFail($id)->acquisition_source);
    }

    public function test_page_navigation_types_and_duplicate_document_events_are_counted_separately(): void
    {
        $this->browser();
        $visit = $this->visit(['utm_source' => 'facebook', 'utm_campaign' => 'winter']);
        $page = (string) Str::uuid();
        foreach (range(1, 2) as $i) {
            $this->event($visit, 'page_view', ['page_id' => $page, 'navigation_type' => 'navigate']);
        }
        foreach (['reload', 'back_forward', 'unknown'] as $type) {
            $this->event($visit, 'page_view', ['page_id' => (string) Str::uuid(), 'navigation_type' => $type]);
        }
        $this->event($visit, 'pricing_open');
        $this->event($visit, 'pricing_open');
        $this->event($visit, 'order_click', ['source' => 'pricing']);
        $stats = app(AnalyticsRepository::class)->getTrafficStats('today');
        $this->assertSame(4, $stats['pageViews']);
        foreach (['pageNavigations', 'pageReloads', 'pageBackReturns', 'pageUnknown'] as $key) {
            $this->assertSame(1, $stats[$key]);
        }
        $this->assertSame(2, $stats['pricingOpens']);
        $this->assertSame(1, $stats['reports']['totals']['visits']);
        $this->assertSame(100.0, $stats['reports']['totals']['whatsappRate']);
    }

    public function test_campaign_conversion_is_per_visit_and_direct_whatsapp_does_not_require_pricing(): void
    {
        $this->browser();
        $first = $this->visit(['utm_source' => 'facebook', 'utm_campaign' => 'winter', 'utm_content' => 'video_a']);
        $this->event($first, 'page_view');
        $this->event($first, 'order_click', ['source' => 'design']);
        $this->event($first, 'order_click', ['source' => 'design']);
        $this->browser();
        $second = $this->visit(['utm_source' => 'facebook', 'utm_campaign' => 'winter', 'utm_content' => 'video_a']);
        $this->event($second, 'page_view');
        $this->event($second, 'engagement');
        $third = $this->visit(['utm_source' => 'tiktok', 'utm_campaign' => 'winter', 'utm_content' => 'video_b']);
        $this->event($third, 'page_view');
        $this->event($third, 'pricing_open');
        $reports = app(AnalyticsRepository::class)->getTrafficStats('today')['reports'];
        $this->assertSame(3, $reports['totals']['visits']);
        $this->assertSame(33.3, $reports['totals']['whatsappRate']);
        $this->assertSame(3, $reports['totals']['engaged']);
        $this->assertSame(2, $reports['campaigns'][0]['visits']);
        $this->assertSame(1, $reports['campaigns'][0]['whatsapp']);
        $this->assertSame(0, $reports['campaigns'][0]['pricing']);
        $this->assertSame(50.0, $reports['campaigns'][0]['whatsappRate']);
    }

    public function test_foreign_visit_ids_are_rejected_and_legacy_data_is_not_invented_as_device_data(): void
    {
        $this->browser();
        $foreign = $this->visit();
        $this->browser();
        $this->postJson('/track', ['event' => 'order_click', 'visit_id' => $foreign])->assertUnprocessable();
        Analytics::create(['session_id' => 'old', 'event' => 'page_view']);
        $stats = app(AnalyticsRepository::class)->getTrafficStats('today');
        $this->assertSame(1, $stats['pageViews']);
        $this->assertSame(1, $stats['pageUnknown']);
        $this->assertSame(0, $stats['reports']['totals']['visits']);
        $this->assertSame([], $stats['reports']['devices']);
    }

    public function test_catalog_exploration_uses_distinct_design_impressions_and_period_rates_use_visit_start(): void
    {
        $this->travelTo(now()->setDateTime(2026, 12, 2, 21, 55, 0));
        $this->browser();
        $yesterday = $this->visit(['utm_source' => 'instagram', 'utm_campaign' => 'yesterday']);
        $this->event($yesterday, 'page_view');
        $this->travel(10)->minutes(); // Now after midnight in Cairo.
        $this->event($yesterday, 'order_click');
        $this->browser();
        $today = $this->visit(['utm_source' => 'tiktok', 'utm_campaign' => 'today']);
        $this->event($today, 'page_view');
        foreach (range(1, 3) as $i) {
            $design = Design::create(['title' => 'تصميم '.$i]);
            $this->event($today, 'design_view', ['value' => (string) $design->id]);
            $this->event($today, 'design_view', ['value' => (string) $design->id]);
        }
        $reports = app(AnalyticsRepository::class)->getTrafficStats('today')['reports'];
        $this->assertSame(1, $reports['totals']['visits']);
        $this->assertSame(1, $reports['totals']['explored']);
        $this->assertSame(0, $reports['totals']['whatsapp']);
        $this->assertSame('today', $reports['campaigns'][0]['label']);
    }

    public function test_csv_export_is_admin_only_and_escapes_spreadsheet_formulas(): void
    {
        $this->get('/admin/analytics/campaigns.csv')->assertRedirect('/login');
        $this->browser();
        $visit = $this->visit(['utm_source' => 'facebook', 'utm_campaign' => '=1+1', 'utm_content' => '@SUM(A1)']);
        $this->event($visit, 'page_view');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        $response = $this->get('/admin/analytics/campaigns.csv?period=today')->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringContainsString("'@SUM(A1)", $csv);
        $this->get('/admin/analytics?period=today')->assertOk()->assertSee('نتائج الحملات وجودة الزيارات')->assertSee('إعادة تحميل الصفحة')->assertSee('اعمل رابط تتبّع لإعلانك');
    }
}
