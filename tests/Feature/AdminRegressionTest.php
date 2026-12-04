<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Design;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'owner')->value('id')]);
    }

    public function test_settings_accept_put_and_post_and_only_save_validated_keys(): void
    {
        $this->actingAs($this->admin());
        foreach (['put', 'post'] as $method) {
            $this->{$method}('/admin/settings', ['whatsapp_number' => '+20 100 000 0000', 'whatsapp_message' => 'مرحباً', 'untrusted' => 'value'])
                ->assertSessionHasNoErrors()->assertRedirect(route('admin.settings'));
        }
        $this->assertDatabaseHas('settings', ['key' => 'whatsapp_number', 'value' => '201000000000']);
        $this->assertDatabaseMissing('settings', ['key' => 'untrusted']);
    }

    public function test_message_routes_bind_the_requested_message_and_soft_delete_it(): void
    {
        $message = ContactMessage::create(['name' => 'عميل', 'email' => 'client@example.com', 'message' => 'تفاصيل الطلب']);
        $this->actingAs($this->admin())->get('/admin/messages/'.$message->id)->assertOk()->assertSee('تفاصيل الطلب');
        $this->assertDatabaseHas('contact_messages', ['id' => $message->id, 'is_read' => true]);
        $this->delete('/admin/messages/'.$message->id)->assertRedirect(route('admin.messages.index'));
        $this->assertSoftDeleted($message);
        $this->get('/admin/messages/99999')->assertNotFound();
    }

    public function test_admin_pages_render_and_active_non_admin_users_cannot_access_them(): void
    {
        $this->actingAs($this->admin());
        foreach (['/admin', '/admin/settings', '/admin/designs', '/admin/messages', '/admin/designs/create'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => null]))->get('/admin/settings')->assertForbidden();
    }

    public function test_design_codes_and_image_uploads_work_when_creating_and_updating(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->post('/admin/designs', [
            'title' => '2027', 'subtitle' => '1000', 'is_active' => '1',
            'image' => UploadedFile::fake()->image('invitation.png', 900, 1200),
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.designs.index'));
        $design = Design::where('title', '2027')->firstOrFail();
        $this->assertNotNull($design->media);
        Storage::disk('public')->assertExists($design->media->path);
        $this->put('/admin/designs/'.$design->id, ['title' => '2028', 'is_active' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.designs.index'));
        $this->assertSame('2028', $design->fresh()->title);
        $this->assertNotNull($design->fresh()->image_url);
    }
}
