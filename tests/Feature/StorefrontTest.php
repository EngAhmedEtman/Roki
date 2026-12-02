<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\Setting;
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
        for ($i = 0; $i < 13; $i++) {
            $design = Design::create(['title' => '<img src=x onerror=alert(1)> "دعوة"', 'notes' => 'private admin note', 'is_active' => true]);
            $design->media()->create(['path' => 'designs/test.webp', 'disk' => 'public', 'file_name' => 'test.webp', 'size' => 100, 'collection_name' => 'designs']);
        }
        $response = $this->get('/?page=2', ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk()->assertJsonPath('next_page_url', null)->assertJsonPath('total', 13);
        $html = $response->json('html');
        $this->assertStringContainsString('/storage/designs/test.webp', $html);
        $this->assertStringContainsString('https://wa.me/201000000000', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('private admin note', $html);
        preg_match('/href="(https:\/\/wa\.me\/[^\"]+)"/', $html, $match);
        $this->assertNotEmpty($match);
        parse_str(parse_url(html_entity_decode($match[1]), PHP_URL_QUERY), $query);
        $loadedDesign = Design::oldest('id')->first();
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
}
