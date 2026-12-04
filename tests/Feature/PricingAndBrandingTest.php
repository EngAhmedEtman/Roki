<?php

namespace Tests\Feature;

use App\Models\Role;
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
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
        $data = ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً'];
        $this->put('/admin/settings', $data + [
            'pricing_tiers_present' => '1', 'pricing_tiers' => [['min' => 30, 'max' => 50, 'price' => '2.25']],
            'pricing_ribbon' => '0', 'pricing_chocolate' => '3.50', 'pricing_sticker' => '',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings'));

        $this->assertDatabaseHas('settings', ['key' => 'pricing_tiers', 'value' => '[{"min":30,"max":50,"price":"2.25"}]']);
        $this->assertDatabaseHas('settings', ['key' => 'pricing_sticker', 'value' => null]);
        $this->get('/')->assertOk()->assertViewHas('pricing', fn ($pricing) => $pricing === [
            'prices' => ['ribbon' => 0, 'chocolate' => 350, 'sticker' => null],
            'tiers' => [['min' => 30, 'max' => 50, 'unitCents' => 225]], 'minimumQuantity' => 30, 'shippingRates' => [], 'currency' => 'ج.م.',
        ]);

        $this->put('/admin/settings', $data + ['pricing_tiers_present' => '1'])->assertSessionHasNoErrors();
        $this->get('/')->assertViewHas('pricing', fn ($pricing) => $pricing['tiers'] === []);
    }

    public function test_invalid_prices_and_unauthorised_changes_are_rejected(): void
    {
        $data = ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً', 'pricing_tiers' => [['min' => 30, 'max' => 50, 'price' => '-1']], 'pricing_ribbon' => '1.234', 'pricing_chocolate' => 'wrong'];
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => null]))
            ->put('/admin/settings', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]))
            ->put('/admin/settings', $data)->assertSessionHasErrors(['pricing_tiers.0.price', 'pricing_ribbon', 'pricing_chocolate']);
        $this->assertDatabaseMissing('settings', ['key' => 'pricing_tiers']);
    }

    public function test_unconfigured_prices_are_null_and_social_metadata_is_server_rendered(): void
    {
        $response = $this->get('/');
        $response->assertOk()->assertSee('property="og:image"', false)->assertSee('name="twitter:card"', false)
            ->assertSee('rel="icon"', false)->assertSee('brand/preview.jpg', false)->assertSee('id="pricing-dialog"', false)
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
        $this->assertSame(0, imagecolorat($preview, 980, 95) & 0xFFFFFF);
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

    public function test_social_preview_is_a_small_product_cover_with_a_versioned_jpeg_url(): void
    {
        $preview = $this->get('/brand/preview.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($preview->getContent());
        $this->assertSame([1200, 630], [$size[0], $size[1]]);
        $this->assertLessThan(300000, strlen($preview->getContent()));
        $this->get('/')->assertSee('-cards-v2', false)->assertSee('content="image/jpeg"', false);
    }

    public function test_tiers_are_sorted_and_drive_the_minimum_and_available_quantity_presets(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
        $this->put('/admin/settings', [
            'whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً',
            'pricing_tiers' => [['min' => 100, 'max' => 200, 'price' => '2.00'], ['min' => 75, 'max' => 100, 'price' => '3.00']],
        ])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertViewHas('pricing', fn ($pricing) => $pricing['minimumQuantity'] === 75 && $pricing['tiers'][1]['unitCents'] === 200)
            ->assertSee('min="75"', false)->assertDontSee('name="quantity_preset" value="50"', false)
            ->assertDontSee('id="pricing-quantity" type="number" min="75" max=', false);
        $this->get('/admin/settings')->assertOk()->assertSee('name="pricing_tiers[0][min]"', false)->assertSee('name="pricing_tiers[1][price]"', false);
    }

    public function test_overlaps_gaps_reversed_ranges_and_incomplete_rows_do_not_replace_saved_tiers(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
        $original = '[{"min":30,"max":100,"price":"3.00"}]';
        Setting::create(['key' => 'pricing_tiers', 'value' => $original]);
        foreach ([
            [['min' => 30, 'max' => 60, 'price' => 3], ['min' => 50, 'max' => 100, 'price' => 2]],
            [['min' => 30, 'max' => 50, 'price' => 3], ['min' => 55, 'max' => 100, 'price' => 2]],
            [['min' => 50, 'max' => 30, 'price' => 3]],
            [['min' => 30, 'max' => 50, 'price' => 3], ['min' => 30, 'max' => 100, 'price' => 2]],
            [['min' => 30, 'max' => 50]],
        ] as $tiers) {
            $this->put('/admin/settings', ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً', 'pricing_tiers' => $tiers])->assertSessionHasErrors();
            $this->assertSame($original, Setting::where('key', 'pricing_tiers')->value('value'));
        }
    }

    public function test_shipping_rates_can_be_added_edited_and_cleared_and_are_shown_below_the_subtotal(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]));
        $data = ['whatsapp_number' => '201000000000', 'whatsapp_message' => 'مرحباً'];
        $this->put('/admin/settings', $data + ['shipping_rates' => [
            ['label' => 'القاهرة', 'price' => '50'], ['label' => 'مدن أخرى', 'price' => '60.50'], ['label' => '', 'price' => '70'],
        ]])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('والشحن حسب المنطقة')->assertSee('إجمالي بدون الشحن')->assertSee('القاهرة')
            ->assertSee('50 ج.م.')->assertSee('60.5 ج.م.')->assertSee('70 ج.م.')->assertDontSee('50.00 ج.م.')
            ->assertViewHas('pricing', fn ($pricing) => array_column($pricing['shippingRates'], 'cents') === [5000, 6050, 7000]);
        $this->put('/admin/settings', $data + ['shipping_rates_present' => '1'])->assertSessionHasNoErrors();
        $this->get('/')->assertViewHas('pricing', fn ($pricing) => $pricing['shippingRates'] === []);
    }

    public function test_previous_card_price_remains_available_until_the_first_tiers_save(): void
    {
        Setting::create(['key' => 'pricing_card', 'value' => '2.50']);
        $this->get('/')->assertOk()->assertViewHas('pricing', fn ($pricing) => $pricing['tiers'][0]['unitCents'] === 250);
        Setting::create(['key' => 'pricing_tiers', 'value' => '[]']);
        $this->get('/')->assertViewHas('pricing', fn ($pricing) => $pricing['tiers'] === []);
    }
}
