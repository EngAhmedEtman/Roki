<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\Inventory\ManualStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleOrderFollowupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function payload(array $extra = []): array
    {
        return array_replace(['customer_name' => 'عميل العربون', 'phone' => '01012345678', 'shipping' => '15', 'discount' => '5.10', 'extra' => '1.25', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'custom', 'title' => 'كارت', 'quantity' => 2, 'unit_price' => '10.10'], ['catalog_key' => 'custom', 'title' => 'استيكر', 'quantity' => 3, 'unit_price' => '20.05']]], $extra);
    }

    public function test_deposit_uses_exact_cents_and_does_not_reduce_the_gross_total(): void
    {
        $data = $this->payload(['deposit' => '٣٠٫٢٥']);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertSame(9150, $order->total_cents);
        $this->assertSame(3025, $order->deposit_cents);
        $this->assertSame(6125, $order->remaining_cents);
        $this->assertSame('new', $order->status);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('simple_orders', 1);
        $edit = array_replace($data, ['version' => 1, 'deposit' => '40']);
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $this->assertSame(5150, $order->fresh()->remaining_cents);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame(4000, $order->fresh()->deposit_cents);
        $this->get(route('admin.simple-orders.show', $order))->assertOk()->assertSee('العربون')->assertSee('المتبقي بعد العربون')->assertSee('51.5');
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('simple_account_entries', 0);
    }

    public function test_bad_deposits_and_overpayments_do_not_write_partial_orders_or_files(): void
    {
        foreach (['-1', '1.001', '1e2', '100', '1000000000000'] as $deposit) {
            $data = $this->payload(['deposit' => $deposit]);
            $data['items'][0]['image'] = UploadedFile::fake()->image('design.png');
            $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasErrors('deposit');
        }
        $this->assertDatabaseCount('simple_orders', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $data = $this->payload(['deposit' => '91.50']);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertSame(0, $order->remaining_cents);
        unset($data['deposit']);
        $this->post(route('admin.simple-orders.update', $order), array_replace($data, ['version' => 1, 'discount' => '10']))->assertSessionHasErrors('deposit');
        $this->assertSame(1, $order->fresh()->version);
    }

    public function test_old_clients_keep_deposits_on_edit_and_zero_deposit_replays_are_compatible(): void
    {
        $data = $this->payload();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.store'), array_replace($data, ['deposit' => '0.00']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('simple_orders', 1);
        $order = SimpleOrder::firstOrFail();
        $this->post(route('admin.simple-orders.update', $order), array_replace($data, ['version' => 1, 'deposit' => '20']))->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.update', $order), array_replace($data, ['version' => 2, 'shipping' => '16']))->assertSessionHasNoErrors();
        $this->assertSame(2000, $order->fresh()->deposit_cents);
        $this->post(route('admin.simple-orders.update', $order), array_replace($data, ['version' => 3, 'deposit' => '']))->assertSessionHasNoErrors();
        $this->assertSame(0, $order->fresh()->deposit_cents);
    }

    public function test_all_followup_statuses_only_change_order_metadata_and_preserve_media_and_stock(): void
    {
        $item = app(ManualStockService::class)->create(['name' => 'شوكولاتة', 'unit' => 'قطعة', 'opening_quantity' => '1', 'idempotency_key' => (string) Str::uuid()]);
        $data = $this->payload(['deposit' => '30.25', 'pdfs' => [UploadedFile::fake()->createWithContent('print.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF")]]);
        $data['items'][0]['image'] = UploadedFile::fake()->image('card.png');
        $data['items'][1]['catalog_key'] = 'manual:'.$item->id;
        $data['items'][1]['title'] = $item->name;
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $tables = ['manual_stock_items', 'manual_stock_movements', 'products', 'stock_movements', 'accounts', 'ledger_transactions', 'simple_account_books', 'simple_account_entries', 'independent_custody_holders', 'independent_custody_entries', 'simple_order_items', 'simple_order_attachments'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()]);
        $files = Storage::disk('local')->allFiles();
        foreach (['at_courier', 'delivered', 'collection_requested', 'collected', 'new'] as $index => $status) {
            $this->from(route('admin.simple-orders.index'))->post(route('admin.simple-orders.status', $order), ['status' => $status, 'version' => $index + 1])->assertSessionHasNoErrors()->assertRedirect(route('admin.simple-orders.index'));
            $this->assertSame($status, $order->fresh()->status);
            $this->assertSame($index + 2, $order->fresh()->version);
            $this->assertSame(9150, $order->fresh()->total_cents);
            $this->assertSame(3025, $order->fresh()->deposit_cents);
        }
        foreach ($before as $table => $value) {
            $this->assertSame($value, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertSame($files, Storage::disk('local')->allFiles());
        $this->get(route('admin.simple-orders.index', ['status' => 'new']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $this->get(route('admin.simple-orders.index', ['status' => 'collected']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
    }

    public function test_stale_status_changes_and_stale_full_edits_cannot_overwrite_each_other(): void
    {
        $data = $this->payload(['deposit' => '10']);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $route = route('admin.simple-orders.status', $order);
        $this->post($route, ['status' => 'at_courier', 'version' => 1])->assertSessionHasNoErrors();
        $this->post($route, ['status' => 'at_courier', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $order->fresh()->version);
        $this->post($route, ['status' => 'collected', 'version' => 1])->assertSessionHasErrors('status');
        $this->post(route('admin.simple-orders.update', $order), array_replace($data, ['version' => 1, 'deposit' => '0']))->assertSessionHasErrors('version');
        $this->assertSame('at_courier', $order->fresh()->status);
        $this->assertSame(1000, $order->fresh()->deposit_cents);
        foreach (['done', 'cancelled', 'unknown'] as $invalid) {
            $this->post($route, ['status' => $invalid, 'version' => 2])->assertSessionHasErrors('status');
        }
        $this->post($route, ['status' => 'delivered'])->assertSessionHasErrors('version');
    }

    public function test_status_permission_and_legacy_statuses_remain_safe(): void
    {
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $order->update(['status' => 'done']);
        $this->get(route('admin.simple-orders.index'))->assertOk()->assertSee('تم (قديم)');
        $role = Role::create(['key' => 'status-denied-test', 'name' => 'دور تجريبي', 'permissions' => []]);
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $this->actingAs($user)->post(route('admin.simple-orders.status', $order), ['status' => 'collected', 'version' => 1])->assertForbidden();
        $role->update(['permissions' => ['simple_orders.manage']]);
        $this->actingAs($user->fresh())->post(route('admin.simple-orders.status', $order), ['status' => 'at_courier', 'version' => 1])->assertSessionHasNoErrors();
        $this->assertSame('at_courier', $order->fresh()->status);
    }
}
