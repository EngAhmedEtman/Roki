<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\ManualStockItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\SimpleOrder;
use App\Models\User;
use App\Services\Inventory\ManualStockService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SimpleOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
    }

    private function payload(array $extra = []): array
    {
        $manual = ManualStockItem::firstOrCreate(['name' => 'كروت'], ['unit' => 'قطعة', 'creation_key' => (string) Str::uuid()]);

        return array_replace(['customer_name' => 'عميل الأوردر البسيط', 'phone' => '٠١٠١٢٣٤٥٦٧٨', 'address' => 'القاهرة', 'status' => 'new', 'shipping' => '15', 'discount' => '5.10', 'extra' => '1.25', 'idempotency_key' => (string) Str::uuid(), 'items' => [['catalog_key' => 'manual:'.$manual->id, 'title' => 'كروت', 'quantity' => '٢', 'unit_price' => '١٠٫١٠'], ['catalog_key' => 'manual:'.$manual->id, 'title' => 'شوكولاتة', 'quantity' => '3', 'unit_price' => '20.05']]], $extra);
    }

    public function test_exact_totals_arabic_input_and_invoice_pages(): void
    {
        $this->get(route('admin.simple-orders.create'))->assertOk()->assertSee('ملخص الفاتورة')->assertDontSee('name="paid"', false);
        $this->post(route('admin.simple-orders.store'), $this->payload(['total_cents' => 1]))->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertSame(8035, $order->subtotal_cents);
        $this->assertSame(9150, $order->total_cents);
        $this->assertSame('01012345678', $order->phone);
        $this->assertSame(2, $order->items()->count());
        $this->get(route('admin.simple-orders.show', $order))->assertOk()->assertSee('SO-000001')->assertSee('91.5');
        $this->get(route('admin.simple-orders.edit', $order))->assertOk()->assertSee('كروت');
        $this->get(route('admin.simple-orders.index', ['q' => $order->code]))->assertOk()->assertSee('عميل الأوردر البسيط');
    }

    public function test_duplicate_creates_and_conflicting_replays(): void
    {
        $data = $this->payload();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.store'), array_replace($data, ['extra' => '2']))->assertSessionHasErrors('items');
        $this->assertDatabaseCount('simple_orders', 1);
        $this->assertDatabaseCount('simple_order_items', 2);
    }

    public function test_stale_updates_do_not_overwrite_newer_orders(): void
    {
        $create = $this->payload();
        $this->post(route('admin.simple-orders.store'), $create)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $update = $this->payload(['version' => 1, 'shipping' => '20']);
        $this->post(route('admin.simple-orders.update', $order), $update)->assertSessionHasNoErrors();
        $this->post(route('admin.simple-orders.update', $order), array_replace($update, ['shipping' => '30']))->assertSessionHasErrors('version');
        $this->post(route('admin.simple-orders.store'), $create)->assertSessionHasNoErrors();
        $this->assertSame(2000, $order->fresh()->shipping_cents);
        $this->assertSame(2, $order->fresh()->version);
    }

    public function test_invalid_amounts_discount_and_overflow_do_not_create_partial_orders(): void
    {
        $this->post(route('admin.simple-orders.store'), $this->payload(['discount' => '1000']))->assertSessionHasErrors('discount');
        $this->post(route('admin.simple-orders.store'), $this->payload(['items' => [['catalog_key' => 'manual:'.ManualStockItem::first()->id, 'title' => 'ضخم', 'quantity' => 1000000, 'unit_price' => '999999999999.99']]]))->assertSessionHasErrors('items.0.unit_price');
        $this->post(route('admin.simple-orders.store'), $this->payload(['items' => [['title' => 'صنف', 'quantity' => 0, 'unit_price' => '-1']]]))->assertSessionHasErrors(['items.0.quantity', 'items.0.unit_price']);
        $this->assertDatabaseCount('simple_orders', 0);
        $this->assertDatabaseCount('simple_order_items', 0);
    }

    public function test_catalog_uses_saved_snapshots_without_writing_to_existing_systems(): void
    {
        $design = Design::create(['title' => 'تصميم للتجربة', 'is_active' => true]);
        $product = Product::create(['name' => 'صنف رئيسي', 'unit' => 'قطعة', 'sale_price_cents' => 1000, 'is_active' => true]);
        $tables = ['products', 'designs', 'customer_orders', 'customer_order_items', 'accounts', 'ledger_transactions', 'simple_account_books', 'simple_account_entries', 'stock_movements', 'manual_stock_items', 'manual_stock_movements', 'independent_custody_holders', 'independent_custody_entries'];
        $this->payload();
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()]);
        $data = $this->payload();
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        foreach ($before as $table => $value) {
            $this->assertSame($value, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $design->update(['title' => 'اسم مختلف']);
        $this->assertSame('كروت', SimpleOrder::firstOrFail()->items()->first()->title);
        $this->post(route('admin.simple-orders.store'), $this->payload(['items' => [['catalog_key' => 'product:'.$product->id, 'title' => 'غير متاح', 'quantity' => 1, 'unit_price' => '10']]]))->assertSessionHasErrors('items.0.catalog_key');
        $this->get(route('admin.simple-orders.edit', SimpleOrder::firstOrFail()))->assertOk();
    }

    public function test_order_access_uses_a_separate_permission(): void
    {
        $role = Role::create(['key' => 'orders-only-test', 'name' => 'اختبار', 'permissions' => []]);
        $user = User::factory()->create(['role_id' => $role->id, 'is_active' => true]);
        $this->actingAs($user)->get(route('admin.simple-orders.create'))->assertForbidden();
        $this->post(route('admin.simple-orders.store'), $this->payload())->assertForbidden();
        $role->update(['permissions' => ['simple_orders.manage']]);
        $this->actingAs($user->fresh())->get(route('admin.simple-orders.create'))->assertOk();
        $this->get('/admin/treasury')->assertForbidden();
    }

    public function test_order_saves_and_attempted_status_changes_never_move_stock(): void
    {
        $item = app(ManualStockService::class)->create(['name' => 'صنف بكمية يدوية', 'unit' => 'قطعة', 'opening_quantity' => '5', 'idempotency_key' => (string) Str::uuid()]);
        $data = $this->payload(['items' => [['catalog_key' => 'manual:'.$item->id, 'title' => $item->name, 'quantity' => 100, 'unit_price' => '2']]]);
        $tables = ['manual_stock_items', 'manual_stock_movements', 'products', 'stock_movements', 'accounts', 'ledger_transactions', 'simple_account_books', 'simple_account_entries', 'independent_custody_holders', 'independent_custody_entries'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()]);

        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::latest('id')->firstOrFail();
        foreach (['done', 'cancelled', 'new'] as $index => $status) {
            $edit = array_replace($data, ['version' => $index + 1, 'status' => $status]);
            $edit['items'][0]['id'] = $order->items()->first()->id;
            $edit['items'][0]['quantity'] = 1000 + $index;
            $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
            $this->assertSame('new', $order->fresh()->status);
        }
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        foreach ($before as $table => $value) {
            $this->assertSame($value, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertSame(5000, $item->fresh()->quantity_milli);
        $this->assertSame(1, $item->movements()->count());

        $this->post(route('admin.manual-stock.move'), ['item_id' => $item->id, 'type' => 'out', 'quantity' => '2', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(3000, $item->fresh()->quantity_milli);
        $this->assertSame(2, $item->movements()->count());
    }

    public function test_orders_default_to_new_without_a_status_field_and_keep_existing_records_unchanged(): void
    {
        $data = $this->payload();
        unset($data['status']);
        $this->post(route('admin.simple-orders.store'), $data)->assertSessionHasNoErrors();
        $order = SimpleOrder::firstOrFail();
        $this->assertSame('new', $order->status);
        $this->get(route('admin.simple-orders.create'))->assertOk()->assertDontSee('name="status"', false)->assertSee('كود أراميكس (اختياري)');
        $this->get(route('admin.simple-orders.index'))->assertOk()->assertSee('في شركة الشحن')->assertSee('تم التحصيل');
        $order->update(['status' => 'done']);
        $edit = array_replace($data, ['version' => 1, 'aramex_code' => 'OPTIONAL-5000', 'alternate_phone' => '01112345678', 'delivery_date' => '2026-12-20']);
        $edit['items'] = $order->items()->get()->map(fn ($line) => ['id' => $line->id, 'catalog_key' => $line->catalog_key, 'title' => $line->title, 'quantity' => $line->quantity, 'unit_price' => Money::number($line->unit_price_cents)])->all();
        $this->post(route('admin.simple-orders.update', $order), $edit)->assertSessionHasNoErrors();
        $this->assertSame('done', $order->fresh()->status);
        $this->assertSame('OPTIONAL-5000', $order->fresh()->aramex_code);
        $this->assertSame('01112345678', $order->fresh()->alternate_phone);
        $this->assertSame('2026-12-20', $order->fresh()->delivery_date->format('Y-m-d'));
    }
}
