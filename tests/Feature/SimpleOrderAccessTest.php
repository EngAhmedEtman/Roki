<?php

namespace Tests\Feature;

use App\Livewire\Independent\OrderDetails;
use App\Livewire\Independent\OrderEditor;
use App\Livewire\Independent\Orders;
use App\Models\ManualStockItem;
use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SimpleOrderAccessTest extends TestCase
{
    use RefreshDatabase;

    private function operator(array $permissions = ['simple_orders.view', 'simple_orders.create', 'simple_orders.status']): User
    {
        $role = Role::create(['key' => 'operator-'.Str::uuid(), 'name' => 'تسجيل ومتابعة أوردرات', 'permissions' => $permissions]);

        return User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
    }

    private function payload(): array
    {
        return ['customer_name' => 'عميل الصلاحيات', 'phone' => '01012345678', 'shipping' => '10', 'discount' => '0', 'extra' => '0', 'deposit' => '5.25', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'custom', 'title' => 'كارت', 'quantity' => '2', 'unit_price' => '20.10']]];
    }

    public function test_operator_lands_in_simple_orders_and_cannot_open_other_sections(): void
    {
        $user = $this->operator();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('admin.simple-orders.index'));
        $this->get('/dashboard')->assertRedirect(route('admin.simple-orders.index'));
        $this->get('/admin/simple-orders')->assertOk()->assertSee('أوردر جديد')->assertDontSee('href="'.route('admin.simple-accounts.index').'"', false);
        $this->get('/admin/simple-orders/create')->assertOk()->assertDontSee('data-catalog-add', false);
        foreach (['/admin', '/admin/orders', '/admin/orders/create', '/admin/simple-accounts', '/admin/manual-stock', '/admin/independent-custody', '/admin/treasury', '/admin/transactions', '/admin/expenses', '/admin/income', '/admin/courier', '/admin/reports', '/admin/users', '/admin/roles', '/admin/settings', '/admin/designs', '/admin/messages', '/admin/print-studio'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_operator_creates_with_files_and_changes_status_without_editing_orders_or_catalog(): void
    {
        Storage::fake('local');
        $user = $this->operator();
        $this->actingAs($user);
        Livewire::test(OrderEditor::class)
            ->set('uploads.images.0', UploadedFile::fake()->image('card.png'))
            ->set('uploads.pdfs.0', UploadedFile::fake()->createWithContent('print.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF"))
            ->call('saveOrder', $this->payload())->assertHasNoErrors();
        $order = SimpleOrder::with(['items', 'attachments'])->firstOrFail();
        $lineIds = $order->items->modelKeys();
        $this->assertSame($user->id, $order->created_by);
        $this->get(route('admin.simple-orders.show', $order))->assertOk()->assertDontSee('تعديل الأوردر');
        $this->get(route('admin.simple-orders.items.image', [$order, $order->items->first()]))->assertOk();
        $this->get(route('admin.simple-orders.pdfs', $order))->assertOk();
        $this->get(route('admin.simple-orders.edit', $order))->assertForbidden();
        $this->post(route('admin.simple-orders.update', $order), $this->payload())->assertForbidden();
        $this->post(route('admin.simple-orders.catalog.store'), ['name' => 'صنف ممنوع'])->assertForbidden();
        Livewire::test(OrderEditor::class, ['orderId' => $order->id])->assertForbidden();
        Livewire::test(OrderEditor::class)->call('createCatalog', ['name' => 'صنف ممنوع', 'unit' => 'قطعة', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        Livewire::test(Orders::class)->call('changeStatus', $order->id, 'at_courier', 1)->assertHasNoErrors();
        Livewire::test(OrderDetails::class, ['orderId' => $order->id])->call('changeStatus', 'collection_requested', 2)->assertHasNoErrors();
        $this->postJson(route('admin.simple-orders.status', $order), ['status' => 'collected', 'version' => 3])->assertOk();
        $this->assertSame('collected', $order->fresh()->status);
        $this->assertSame(525, $order->fresh()->deposit_cents);
        $this->assertSame($lineIds, $order->items()->pluck('id')->all());
        $this->assertDatabaseCount('simple_order_attachments', 1);
        $this->assertDatabaseCount('manual_stock_items', 0);
        $this->assertDatabaseCount('manual_stock_movements', 0);
        $this->assertDatabaseCount('simple_account_entries', 0);
        $this->assertDatabaseCount('ledger_transactions', 0);
    }

    public function test_view_permission_does_not_allow_creating_or_updating_status(): void
    {
        $this->actingAs($this->operator());
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->actingAs($this->operator(['simple_orders.view']));
        $this->get(route('admin.simple-orders.index'))->assertOk()->assertDontSee('wire:change="changeStatus', false)->assertDontSee('أوردر جديد');
        $this->get(route('admin.simple-orders.create'))->assertForbidden();
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertForbidden();
        $this->postJson(route('admin.simple-orders.status', $order), ['status' => 'collected', 'version' => 1])->assertForbidden();
        Livewire::test(Orders::class)->call('changeStatus', $order->id, 'collected', 1)->assertForbidden();
        Livewire::test(OrderDetails::class, ['orderId' => $order->id])->call('changeStatus', 'collected', 1)->assertForbidden();
        Livewire::test(OrderEditor::class)->assertForbidden();
        $this->assertSame('new', $order->fresh()->status);
        $this->assertDatabaseCount('simple_orders', 1);
    }

    public function test_existing_full_management_permission_keeps_create_edit_status_and_catalog_access(): void
    {
        $this->actingAs($this->operator(['simple_orders.manage']));
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->get(route('admin.simple-orders.edit', $order))->assertOk()->assertSee('data-catalog-add', false);
        Livewire::test(OrderEditor::class, ['orderId' => $order->id])->call('saveOrder', array_replace($this->payload(), ['version' => 1, 'customer_name' => 'تعديل المدير']))->assertHasNoErrors();
        Livewire::test(Orders::class)->call('changeStatus', $order->id, 'delivered', 2)->assertHasNoErrors();
        Livewire::test(OrderEditor::class)->call('createCatalog', ['name' => 'صنف المدير', 'unit' => 'قطعة', 'idempotency_key' => (string) Str::uuid()]);
        $this->assertSame('تعديل المدير', $order->fresh()->customer_name);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame(0, ManualStockItem::firstOrFail()->quantity_milli);
    }
}
