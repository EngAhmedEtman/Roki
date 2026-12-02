<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PricingAndBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_prices_and_clear_them_without_inventing_defaults(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'is_admin' => true]));
        $data = ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً'];
        $this->put('/admin/settings', $data + [
            'pricing_card' => '2.25', 'pricing_ribbon' => '0', 'pricing_chocolate' => '3.50', 'pricing_sticker' => '',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings'));

        $this->assertDatabaseHas('settings', ['key' => 'pricing_card', 'value' => '2.25']);
        $this->assertDatabaseHas('settings', ['key' => 'pricing_sticker', 'value' => null]);
        $this->get('/')->assertOk()->assertViewHas('pricing', fn ($pricing) => $pricing === [
            'prices' => ['card' => 225, 'ribbon' => 0, 'chocolate' => 350, 'sticker' => null], 'currency' => 'ج.م.',
        ]);

        $this->put('/admin/settings', $data + ['pricing_card' => ''])->assertSessionHasNoErrors();
        $this->get('/')->assertViewHas('pricing', fn ($pricing) => $pricing['prices']['card'] === null);
    }

    public function test_invalid_prices_and_unauthorised_changes_are_rejected(): void
    {
        $data = ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً', 'pricing_card' => '-1', 'pricing_ribbon' => '1.234', 'pricing_chocolate' => 'wrong'];
        $this->actingAs(User::factory()->create(['is_active' => true, 'is_admin' => false]))
            ->put('/admin/settings', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_active' => true, 'is_admin' => true]))
            ->put('/admin/settings', $data)->assertSessionHasErrors(['pricing_card', 'pricing_ribbon', 'pricing_chocolate']);
        $this->assertDatabaseMissing('settings', ['key' => 'pricing_card']);
    }

    public function test_unconfigured_prices_are_null_and_social_metadata_is_server_rendered(): void
    {
        $response = $this->get('/');
        $response->assertOk()->assertSee('property="og:image"', false)->assertSee('name="twitter:card"', false)
            ->assertSee('rel="icon"', false)->assertSee('brand/preview.png', false)->assertSee('id="pricing-dialog"', false)
            ->assertViewHas('pricing', fn ($pricing) => count(array_filter($pricing['prices'], fn ($price) => $price !== null)) === 0);
    }

    public function test_brand_images_use_uploaded_logo_and_support_cache_validation(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('logo.png', 100, 100);
        Storage::disk('public')->put('settings/logo.png', file_get_contents($file->getPathname()));
        Setting::create(['key' => 'site_logo', 'value' => 'settings/logo.png']);
        $response = $this->get('/brand/preview.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $size = getimagesizefromstring($response->getContent());
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
        $preview = imagecreatefromstring($response->getContent());
        $this->assertSame(0, imagecolorat($preview, 600, 315) & 0xFFFFFF);
        imagedestroy($preview);
        $this->get('/brand/preview.png', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
        $icon = $this->get('/brand/favicon.png')->assertOk();
        $size = getimagesizefromstring($icon->getContent());
        $this->assertSame([180, 180], [$size[0], $size[1]]);
    }

    public function test_brand_fallback_works_when_logo_is_missing(): void
    {
        $this->get('/brand/preview.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/brand/favicon.png')->assertOk();
        $this->get('/brand/unknown.png')->assertNotFound();
    }
}
