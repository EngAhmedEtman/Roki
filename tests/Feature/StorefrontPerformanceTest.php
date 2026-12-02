<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_html_is_cacheable_without_cookies_or_shared_csrf_tokens(): void
    {
        $response = $this->get('/')->assertOk()->assertDontSee('name="csrf-token"', false)
            ->assertDontSee('fonts.googleapis.com', false)->assertSee('fonts/tajawal-regular.woff2', false)
            ->assertSee('data-session-url=', false)->assertDontSee('role="search"', false)->assertSee('اطلب الآن');
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('s-maxage=30', $response->headers->get('Cache-Control'));
        $this->assertEmpty($response->headers->getCookies());
        $this->get('/?q='.str_repeat('x', 101))->assertStatus(422);
    }

    public function test_visitor_session_is_bootstrapped_separately_and_never_shared_cached(): void
    {
        $response = $this->getJson('/storefront/session')->assertOk();
        $this->assertSame(40, strlen($response->json('csrf_token')));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
    }

    public function test_catalog_json_uses_a_distinct_url_and_keeps_later_images_deferred(): void
    {
        for ($i = 0; $i < 5; $i++) {
            Design::create(['title' => 'تصميم '.$i, 'image' => 'designs/'.$i.'.webp', 'is_active' => true]);
        }
        $response = $this->getJson('/catalog/cards?page=2')->assertOk()->assertJsonPath('next_page_url', null)->assertJsonPath('total', 5);
        $this->assertSame(2, substr_count($response->json('html'), 'class="design-image" data-src='));
        $this->assertStringNotContainsString('fetchpriority="high"', $response->json('html'));
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_header_logo_is_a_small_cacheable_webp_and_retains_source_logo(): void
    {
        Storage::fake('public');
        $logo = UploadedFile::fake()->image('logo.png', 1600, 910);
        Storage::disk('public')->put('settings/logo.png', file_get_contents($logo->getPathname()));
        Setting::create(['key' => 'site_logo', 'value' => 'settings/logo.png']);
        $response = $this->get('/brand/logo.webp')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $size = getimagesizefromstring($response->getContent());
        $this->assertSame([260, 148], [$size[0], $size[1]]);
        $this->assertLessThan(10000, strlen($response->getContent()));
        $this->assertEmpty($response->headers->getCookies());
        Storage::disk('public')->assertExists('settings/logo.png');
        $this->get('/')->assertOk()->assertSee('brand/logo.webp', false)->assertDontSee('src="http://localhost/storage/settings/logo.png"', false);
    }

    public function test_real_image_dimensions_reserve_the_correct_card_ratio(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('card.png', 900, 1600);
        Storage::disk('public')->put('designs/card.png', file_get_contents($file->getPathname()));
        Design::create(['title' => 'كارت', 'image' => 'designs/card.png', 'is_active' => true]);
        $this->get('/')->assertOk()->assertSee('width="900" height="1600"', false)->assertSee('--design-ratio: 0.5625', false);
    }
}
