<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Finance\LedgerVerifier;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CostingAndScreensTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        $this->cash = Account::create(['name' => 'نقدي', 'type' => 'cash']);
        app(LedgerService::class)->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 1000000, 'occurred_on' => '2026-12-01']);
    }

    private function orderPayload(array $items): array
    {
        return ['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'status' => 'new', 'discount' => '0', 'shipping' => '0', 'paid' => '0', 'actual_shipping' => '0', 'idempotency_key' => (string) Str::uuid(), 'items' => $items];
    }

    public function test_product_form_saves_cost_and_sale_price_and_cost_change_revalues_stock(): void
    {
        $this->post('/admin/products', ['name' => 'علبة', 'unit' => 'قطعة', 'cost' => '12.50', 'sale_price' => '20', 'track_stock' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $p = Product::where('name', 'علبة')->firstOrFail();
        $this->assertSame(1250, $p->cost_cents);
        $this->assertSame(2000, $p->sale_price_cents);
        $this->assertSame(0, $p->min_qty);

        $location = StockLocation::where('is_default', true)->value('id');
        app(InventoryService::class)->move($p->id, $location, 10, 'opening', '2026-12-01', 1250);
        // A fixed price change: everything after it (and the stock on hand) uses the new price.
        $this->post('/admin/products/'.$p->id, ['name' => 'علبة', 'unit' => 'قطعة', 'cost' => '15', 'sale_price' => '20', 'track_stock' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1500, $p->fresh()->cost_cents);
        $this->get('/admin/products')->assertOk()->assertSee('150');
        // Saving without a cost keeps the current cost.
        $this->post('/admin/products/'.$p->id, ['name' => 'علبة', 'unit' => 'قطعة', 'cost' => '', 'track_stock' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1500, $p->fresh()->cost_cents);
    }

    public function test_on_demand_product_goes_purchase_then_order_then_out(): void
    {
        $p = Product::create(['name' => 'ورد طبيعي', 'unit' => 'بوكيه', 'track_stock' => false, 'cost_cents' => 0]);
        $supplier = Supplier::create(['name' => 'محل ورد']);
        $inventory = app(InventoryService::class);
        $default = $inventory->defaultLocation();

        // Order first: the product leaves as "needed" (negative balance means it must be bought).
        $this->post('/admin/orders', $this->orderPayload([['kind' => 'product', 'title' => 'ورد طبيعي', 'product_id' => $p->id, 'quantity' => 2, 'unit_price' => '150']]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $inventory->deductForOrder($order, '2026-12-02');
        $this->assertSame(-2, $inventory->quantity($p, $default));

        // Buying it sets the current cost and closes the gap.
        app(PurchaseService::class)->purchase($supplier->id, [['product_id' => $p->id, 'stock_location_id' => $default, 'quantity' => 2, 'unit_cost_cents' => 9000]], '2026-12-02', (string) Str::uuid(), 18000, $this->cash->id);
        $this->assertSame(0, $inventory->quantity($p, $default));
        $this->assertSame(9000, $p->fresh()->cost_cents);

        // A product with a negative balance can still become a stocked product.
        $q = Product::create(['name' => 'بالونة', 'unit' => 'قطعة', 'track_stock' => false]);
        $inventory->move($q->id, $default, -1, 'order_out', '2026-12-02', 0);
        $this->post('/admin/products/'.$q->id, ['name' => 'بالونة', 'unit' => 'قطعة', 'track_stock' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_stocked_product_goes_negative_on_orders_and_open_orders_show_what_to_buy(): void
    {
        $choco = Product::create(['name' => 'شيكولاتة', 'unit' => 'قطعة', 'track_stock' => true, 'cost_cents' => 500]);
        $inventory = app(InventoryService::class);
        $main = $inventory->defaultLocation();
        $custody = StockLocation::create(['name' => 'عهدة موظف']);
        $inventory->move($choco->id, $main, 4, 'opening', '2026-12-01', 500);
        $inventory->transfer($main, $custody->id, [['product_id' => $choco->id, 'quantity' => 2]], '2026-12-01', 'عهدة');

        // Two orders still in preparation: nothing is deducted yet, but 30 pieces are reserved.
        foreach ([10, 20] as $qty) {
            $this->post('/admin/orders', $this->orderPayload([['kind' => 'product', 'title' => 'شيكولاتة', 'product_id' => $choco->id, 'quantity' => $qty, 'unit_price' => '15']]) + ['status' => 'preparing'])->assertSessionHasNoErrors();
        }
        $this->assertSame(4, $inventory->quantity($choco));
        $this->assertSame(30, $inventory->reserved()[$choco->id]);
        $this->assertSame(26, InventoryService::toBuy($inventory->quantity($choco), 30));

        // Making the first order ready deducts it even without enough stock: the main store goes negative.
        $first = CustomerOrder::orderBy('id')->firstOrFail();
        $inventory->deductForOrder($first, '2026-12-02');
        $this->assertSame(-8, $inventory->quantity($choco, $main));
        $this->assertSame(2, $inventory->quantity($choco, $custody->id));
        $this->assertSame(20, $inventory->reserved()[$choco->id]);
        $this->assertSame(26, InventoryService::toBuy($inventory->quantity($choco), 20));
        $this->assertSame([], app(LedgerVerifier::class)->errors());

        $this->get('/admin/products')->assertOk()->assertSee('اشتري المطلوب');
        $this->get('/admin/products/'.$choco->id)->assertOk()->assertSee('محجوز لطلبات تحت التجهيز');
        $this->get('/admin/purchases/create?fill=1')->assertOk()->assertSee('مطلوب شراؤه للطلبات')->assertSee('value="26"', false);

        // Handing stock to custody still needs the stock to really be there.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $inventory->transfer($main, $custody->id, [['product_id' => $choco->id, 'quantity' => 1]], '2026-12-02', 'عهدة');
    }

    public function test_cards_and_stickers_are_not_stock_and_carry_their_own_print_cost(): void
    {
        // The settings no longer price prints: each line's print cost is typed on the order.
        Setting::updateOrCreate(['key' => 'card_print_cost_cents'], ['value' => '300']);
        $this->post('/admin/orders', $this->orderPayload([
            ['kind' => 'design', 'title' => 'كارت', 'quantity' => 100, 'unit_price' => '10', 'unit_cost' => '3'],
            ['kind' => 'sticker', 'title' => 'استيكر', 'quantity' => 40, 'unit_price' => '2', 'unit_cost' => '0.5'],
            ['kind' => 'sticker', 'title' => 'استيكر خاص', 'quantity' => 10, 'unit_price' => '3'],
        ]))->assertSessionHasNoErrors();
        $order = CustomerOrder::with('items')->firstOrFail();
        $this->assertSame([300, 50, null], $order->items->pluck('unit_cost_cents')->map(fn ($c) => $c === null ? null : (int) $c)->all());
        $this->assertSame(100 * 300 + 40 * 50, (int) $order->print_cost_cents);
        // Print lines never touch stock.
        app(InventoryService::class)->deductForOrder($order, '2026-12-02');
        $this->assertDatabaseMissing('stock_movements', ['customer_order_id' => $order->id]);
    }

    public function test_dedicated_action_pages_and_detail_screens_render(): void
    {
        $p = Product::create(['name' => 'شيكولاتة', 'unit' => 'قطعة', 'cost_cents' => 500]);
        $supplier = Supplier::create(['name' => 'مورد']);
        $location = StockLocation::where('is_default', true)->value('id');
        $purchase = app(PurchaseService::class)->purchase($supplier->id, [['product_id' => $p->id, 'stock_location_id' => $location, 'quantity' => 10, 'unit_cost_cents' => 600]], '2026-12-02', (string) Str::uuid(), 0, null);
        $this->assertInstanceOf(Purchase::class, $purchase);
        foreach (['/admin/purchases/create', '/admin/purchases/'.$purchase->id, '/admin/stock/transfer', '/admin/stock/count', '/admin/suppliers/'.$supplier->id, '/admin/products/'.$p->id, '/admin/settings', '/admin/expenses?new=1', '/admin/customers'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->get('/admin/purchases/'.$purchase->id)->assertSee('شيكولاتة')->assertSee('60');
        $this->get('/admin/suppliers/'.$supplier->id)->assertSee('مورد');
    }
}
