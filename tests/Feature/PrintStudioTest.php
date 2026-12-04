<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\PrintAsset;
use App\Models\PrintProject;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrintStudioTest extends TestCase
{
    use RefreshDatabase;

    private function loginAdmin(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        $this->withoutVite();
    }

    private function payload(): array
    {
        return ['title' => 'دعوة أحمد وسارة', 'client_name' => 'أحمد', 'client_phone' => '01000000000', 'version' => 0,
            'document' => ['width_cm' => 10.25, 'height_cm' => 15.5, 'background_asset_id' => null, 'background_mode' => 'contain',
                'paper_color' => '#ffffff', 'layers' => [[
                    'id' => (string) Str::uuid(), 'type' => 'text', 'label' => 'الأسماء', 'text' => 'أحمد وسارة', 'x' => 50, 'y' => 45,
                    'font_size' => 22, 'font_family' => 'amiri', 'bold' => false, 'color' => '#453455', 'align' => 'center',
                    'direction' => 'rtl', 'width' => 85, 'symbol' => 'heart', 'size_cm' => 1, 'asset_id' => null,
                ]]]];
    }

    public function test_centimeter_dimensions_and_each_saved_revision_survive_reload(): void
    {
        $this->loginAdmin();
        $payload = $this->payload();
        $created = $this->postJson(route('admin.print-studio.store'), $payload)->assertCreated()->assertJsonPath('version', 1);
        $project = PrintProject::findOrFail($created->json('id'));
        $this->assertSame(10.25, $project->document['width_cm']);
        $this->assertSame(15.5, $project->document['height_cm']);
        $payload['version'] = 1;
        $payload['document']['layers'][0]['text'] = 'أسماء معدّلة';
        $payload['document']['width_cm'] = 15;
        $payload['document']['height_cm'] = 10;
        $this->putJson(route('admin.print-studio.update', $project), $payload)->assertOk()->assertJsonPath('version', 2);
        $this->assertSame('أسماء معدّلة', $project->fresh()->document['layers'][0]['text']);
        $this->assertSame('أحمد وسارة', $project->versions()->where('version', 1)->first()->snapshot['document']['layers'][0]['text']);
        $this->get(route('admin.print-studio.edit', $project))->assertOk()->assertSee('استوديو الطباعة');
        $this->get(route('admin.print-studio.edit', $project).'?revision=1')->assertOk()->assertSee('نسخة سابقة رقم 1');
    }

    public function test_stale_windows_cannot_overwrite_a_newer_revision(): void
    {
        $this->loginAdmin();
        $payload = $this->payload();
        $id = $this->postJson(route('admin.print-studio.store'), $payload)->json('id');
        $payload['version'] = 1;
        $this->putJson(route('admin.print-studio.update', $id), $payload)->assertOk();
        $payload['title'] = 'تعديل قديم';
        $this->putJson(route('admin.print-studio.update', $id), $payload)->assertConflict();
        $this->assertDatabaseCount('print_project_versions', 2);
        $this->assertDatabaseMissing('print_projects', ['title' => 'تعديل قديم']);
    }

    public function test_invalid_sizes_unknown_assets_and_untrusted_layer_fields_are_rejected(): void
    {
        $this->loginAdmin();
        $payload = $this->payload();
        $payload['document']['width_cm'] = 0;
        $payload['document']['height_cm'] = 101;
        $payload['document']['background_asset_id'] = (string) Str::uuid();
        $payload['document']['layers'][0]['url'] = 'https://untrusted.example/image.svg';
        $this->postJson(route('admin.print-studio.store'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['document.width_cm', 'document.height_cm', 'document.background_asset_id', 'document.layers.0']);
    }

    public function test_assets_are_original_quality_private_and_remain_when_catalog_image_is_deleted(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->loginAdmin();
        $file = UploadedFile::fake()->image('original.png', 1600, 2400);
        $upload = $this->postJson(route('admin.print-studio.assets.store'), ['image' => $file])->assertCreated()
            ->assertJsonPath('width', 1600)->assertJsonPath('height', 2400);
        $asset = PrintAsset::findOrFail($upload->json('id'));
        Storage::disk('local')->assertExists($asset->path);
        $this->get(route('admin.print-studio.assets.show', $asset))->assertOk()->assertHeader('Content-Type', 'image/png');

        $path = $file->store('designs', 'public');
        $design = Design::create(['title' => '1000', 'is_active' => true]);
        $design->media()->create(['collection_name' => 'designs', 'path' => $path, 'file_name' => 'original.png', 'mime_type' => 'image/png', 'disk' => 'public', 'size' => $file->getSize()]);
        $this->get(route('admin.print-studio.create', ['design' => $design->id]))->assertOk();
        $copy = PrintAsset::where('id', '!=', $asset->id)->firstOrFail();
        Storage::disk('public')->delete($path);
        $this->get(route('admin.print-studio.assets.show', $copy))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.print-studio.assets.show', $asset))->assertRedirect(route('login'));
    }

    public function test_copy_for_another_client_keeps_the_original_record_unchanged(): void
    {
        $this->loginAdmin();
        $payload = $this->payload();
        $id = $this->postJson(route('admin.print-studio.store'), $payload)->json('id');
        $this->post(route('admin.print-studio.duplicate', $id))->assertRedirect();
        $copy = PrintProject::where('id', '!=', $id)->firstOrFail();
        $this->assertNull($copy->client_name);
        $this->assertSame(PrintProject::find($id)->document, $copy->document);
        $this->assertSame('أحمد', PrintProject::find($id)->client_name);
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => null]))
            ->get(route('admin.print-studio.index'))->assertForbidden();
    }
}
