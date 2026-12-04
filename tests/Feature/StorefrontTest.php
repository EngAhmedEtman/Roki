<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_shows_only_active_designs_and_supports_search(): void
    {
        Design::create(['title' => 'دعوة زفاف جميلة', 'is_active' => true]);
        Design::create(['title' => 'دعوة خطوبة', 'is_active' => true]);
        Design::create(['title' => 'تصميم سري', 'is_active' => false]);
        $this->get('/')->assertOk()->assertSee('2027')->assertSee('دعوة زفاف جميلة')->assertDontSee('تصميم سري');
        $this->get('/?q='.urlencode('زفاف'))->assertOk()->assertSee('دعوة زفاف جميلة')->assertDontSee('دعوة خطوبة');
    }

    public function test_more_designs_use_media_urls_and_escape_untrusted_titles(): void
    {
        Setting::create(['key' => 'whatsapp_number', 'value' => '201000000000']);
        for ($i = 0; $i < 4; $i++) {
            $design = Design::create(['title' => '<img src=x onerror=alert(1)> "دعوة"', 'notes' => 'private admin note', 'is_active' => true]);
            $design->media()->create(['path' => 'designs/test.webp', 'disk' => 'public', 'file_name' => 'test.webp', 'size' => 100, 'collection_name' => 'designs']);
        }
        $response = $this->get('/?page=2', ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk()->assertJsonPath('next_page_url', null)->assertJsonPath('total', 4);
        $html = $response->json('html');
        $this->assertStringContainsString('/storage/designs/test.webp', $html);
        $this->assertStringContainsString('https://wa.me/201000000000', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('private admin note', $html);
        preg_match('/href="(https:\/\/wa\.me\/[^\"]+)"/', $html, $match);
        $this->assertNotEmpty($match);
        parse_str(parse_url(html_entity_decode($match[1]), PHP_URL_QUERY), $query);
        $loadedDesign = Design::ordered()->skip(3)->first();
        $this->assertStringContainsString($loadedDesign->title, $query['text']);
        $this->assertStringContainsString('كود التصميم: '.$loadedDesign->id, $query['text']);
        $this->assertStringContainsString($loadedDesign->image_url, $query['text']);
    }

    public function test_legacy_image_migration_preserves_original_paths(): void
    {
        $design = Design::create(['title' => 'تصميم قديم', 'image' => 'designs/legacy.png', 'is_active' => true]);
        $migration = require database_path('migrations/2026_11_30_000001_preserve_legacy_design_images.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('designs', ['id' => $design->id, 'image' => 'designs/legacy.png']);
        $this->assertDatabaseCount('media', 1);
        $this->assertStringContainsString('/storage/designs/legacy.png', $design->fresh()->image_url);
    }

    public function test_tracking_updates_design_views_and_rejects_unknown_events(): void
    {
        $design = Design::create(['title' => 'دعوة', 'is_active' => true]);
        $this->postJson('/track', ['event' => 'design_view', 'value' => (string) $design->id])->assertNoContent();
        $this->assertDatabaseHas('designs', ['id' => $design->id, 'views' => 1]);
        $this->postJson('/track', ['event' => 'unexpected'])->assertUnprocessable();
    }

    public function test_changing_contact_number_updates_all_order_links_and_pricing_and_later_batches(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
        for ($i = 0; $i < 4; $i++) {
            Design::create(['title' => 'دعوة '.$i, 'is_active' => true]);
        }

        foreach (['+20 100 000 0000' => '201000000000', '+20 111 111 1111' => '201111111111'] as $input => $number) {
            $this->put('/admin/settings', ['whatsapp_number' => $input, 'whatsapp_message' => 'مرحباً'])
                ->assertSessionHasNoErrors()->assertRedirect(route('admin.settings'));
            $page = $this->get('/')->assertOk()->assertSee('data-whatsapp="'.$number.'"', false);
            preg_match_all('/href="(https:\/\/wa\.me\/[^\"]+)"/', $page->getContent(), $links);
            $this->assertGreaterThanOrEqual(7, count($links[1]));
            foreach ($links[1] as $link) {
                $this->assertSame('/'.$number, parse_url(html_entity_decode($link), PHP_URL_PATH));
            }

            $batch = $this->get('/?page=2', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            preg_match_all('/href="(https:\/\/wa\.me\/[^\"]+)"/', $batch->json('html'), $links);
            $this->assertCount(1, $links[1]);
            $this->assertSame('/'.$number, parse_url(html_entity_decode($links[1][0]), PHP_URL_PATH));
        }
    }

    public function test_catalog_is_loaded_in_three_card_batches_and_images_wait_until_near_the_viewport(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $design = Design::create(['title' => 'تصميم '.$i, 'is_active' => true]);
            $design->media()->create(['path' => 'designs/'.$i.'.webp', 'disk' => 'public', 'file_name' => $i.'.webp', 'size' => 100, 'collection_name' => 'designs']);
        }
        $first = $this->get('/')->assertOk()->assertViewHas('designs', fn ($designs) => $designs->count() === 3 && $designs->total() === 8);
        $this->assertSame(2, substr_count($first->getContent(), 'class="design-image" data-src='));
        $this->assertStringContainsString('loading="eager" fetchpriority="high"', $first->getContent());
        $this->assertStringContainsString('<noscript><img src=', $first->getContent());
        $this->assertDoesNotMatchRegularExpression('/<img class="design-image"[^>]*\ssrc=/', $first->getContent());

        $ids = [];
        preg_match_all('/<article id="design-(\d+)"/', $first->getContent(), $matches);
        array_push($ids, ...$matches[1]);
        foreach ([2 => 3, 3 => 2] as $page => $expectedCount) {
            $batch = $this->get('/?page='.$page, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('total', 8);
            preg_match_all('/<article id="design-(\d+)"/', $batch->json('html'), $matches);
            $this->assertCount($expectedCount, $matches[1]);
            array_push($ids, ...$matches[1]);
            $this->assertSame($page < 3, $batch->json('next_page_url') !== null);
        }
        $this->assertCount(8, array_unique($ids));
    }

    public function test_search_is_preserved_when_loading_more_cards(): void
    {
        for ($i = 0; $i < 4; $i++) {
            Design::create(['title' => 'دعوة خطوبة '.$i, 'is_active' => true]);
        }
        Design::create(['title' => 'كارت تخرج', 'is_active' => true]);
        $first = $this->get('/?q='.urlencode('خطوبة'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonPath('total', 4);
        parse_str(parse_url($first->json('next_page_url'), PHP_URL_QUERY), $query);
        $this->assertSame('خطوبة', $query['q']);
        $this->assertSame('2', $query['page']);
        $this->get('/?'.http_build_query($query), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('next_page_url', null)->assertJsonPath('total', 4)->assertDontSee('كارت تخرج');
    }
}
