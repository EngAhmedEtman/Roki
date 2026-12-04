<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\LedgerVerifier;
use App\Services\Orders\OrderFinanceService;
use App\Services\Reports\AttentionService;
use App\Services\Reports\ReportService;
use App\Support\CairoDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]);
        $this->actingAs($this->owner);
        $this->cash = Account::create(['name' => 'نقدي', 'type' => 'cash']);
        app(LedgerService::class)->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 500000, 'occurred_on' => '2026-12-01']);
        Setting::updateOrCreate(['key' => 'card_print_cost_cents'], ['value' => '300']);
        // More than one print shop and no default: the order has no print shop bill.
        Supplier::create(['name' => 'مطبعة 1', 'type' => 'print']);
        Supplier::create(['name' => 'مطبعة 2', 'type' => 'print']);
    }

    private function payload(array $items, array $extra = []): array
    {
        return $extra + ['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'status' => 'new', 'discount' => '0', 'shipping' => '60', 'paid' => '0', 'delivery_method' => 'aramex', 'idempotency_key' => (string) Str::uuid(), 'items' => $items];
    }

    public function test_every_cost_is_automatic_unless_typed_for_this_order_and_print_counts_without_a_print_shop(): void
    {
        $box = Product::create(['name' => 'بوكس', 'unit' => 'قطعة', 'track_stock' => false, 'cost_cents' => 15000]);
        $ribbon = Product::create(['name' => 'شريطة', 'unit' => 'قطعة', 'track_stock' => false, 'cost_cents' => 200]);
        $this->post('/admin/orders', $this->payload([
            ['kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => ''],
            ['kind' => 'design', 'title' => 'كارت', 'quantity' => 50, 'unit_price' => '2', 'unit_cost' => ''],
        ], ['supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '']]]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $finance = app(OrderFinanceService::class);

        // Automatic: product cost price, print price from the settings, supply cost price.
        $p = $finance->profitability($order);
        $this->assertNull($order->print_supplier_id);
        $this->assertSame([15000, 15000, 400], [$p['products'], $p['printing'], $p['supplies']]);
        $this->assertSame(46000 - 15000 - 15000 - 400, $p['profit']);

        // Typed for this order only: the products keep their own cost price.
        $item = $order->items()->orderBy('position')->get();
        $this->put('/admin/orders/'.$order->id, $this->payload([
            ['id' => $item[0]->id, 'kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => '180'],
            ['id' => $item[1]->id, 'kind' => 'design', 'title' => 'كارت', 'quantity' => 50, 'unit_price' => '2', 'unit_cost' => '2.5'],
        ], ['version' => $order->version, 'supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '3']]]))->assertSessionHasNoErrors();
        $p = $finance->profitability($order->fresh());
        $this->assertSame([18000, 12500, 600], [$p['products'], $p['printing'], $p['supplies']]);
        $this->assertSame(15000, $box->fresh()->cost_cents);

        // Clearing a typed cost goes back to automatic.
        $order->refresh();
        $this->put('/admin/orders/'.$order->id, $this->payload([
            ['id' => $item[0]->id, 'kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => ''],
            ['id' => $item[1]->id, 'kind' => 'design', 'title' => 'كارت', 'quantity' => 50, 'unit_price' => '2', 'unit_cost' => ''],
        ], ['version' => $order->version, 'supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '']]]))->assertSessionHasNoErrors();
        $p = $finance->profitability($order->fresh());
        $this->assertSame([15000, 15000, 400], [$p['products'], $p['printing'], $p['supplies']]);

        // Delivered: the monthly report counts the same print cost.
        $finance->markDelivered($order->fresh(), CairoDate::today());
        $month = app(ReportService::class)->monthly(substr(CairoDate::today(), 0, 7))['summary'];
        $this->assertSame(15000, $month['الطباعة']);
        $this->assertSame(46000 - 15000 - 15000 - 400, $month['مجمل الربح']);
    }

    public function test_employee_cannot_set_costs(): void
    {
        $box = Product::create(['name' => 'بوكس', 'unit' => 'قطعة', 'track_stock' => false, 'cost_cents' => 15000]);
        $user = User::factory()->create(['role_id' => Role::where('key', 'employee')->value('id'), 'is_active' => true]);
        Employee::create(['name' => 'موظف', 'user_id' => $user->id]);
        $this->actingAs($user)->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => '1']], ['actual_shipping' => '999']))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertNull($order->items()->first()->unit_cost_cents);
        $this->assertNull(app(OrderFinanceService::class)->courierCost($order));
        $this->get('/admin/orders/create')->assertOk()->assertDontSee('ربحك من الأوردر');
    }

    public function test_aramex_shipping_is_asked_when_shipping_and_missing_ones_are_flagged(): void
    {
        $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => '300']]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->get('/admin/orders/create')->assertOk()->assertSee('ربحك من الأوردر');
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('أراميكس أخدت منك شحن كام');

        // Shipped without the amount: flagged on the dashboard and filter.
        $this->post('/admin/orders/'.$order->id.'/status', ['status' => 'shipped', 'occurred_on' => CairoDate::today(), 'courier_cost' => '', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(1, CustomerOrder::missingCourierCost()->count());
        $this->assertContains('طلبات اتشحنت ومتسجلش شحن أراميكس بتاعها', array_column(app(AttentionService::class)->forUser($this->owner), 'label'));
        $this->get('/admin/orders?no_courier_cost=1')->assertOk()->assertSee($order->code);

        // An amount needs the account it was paid from.
        $this->post('/admin/orders/'.$order->id.'/status', ['status' => 'delivered', 'occurred_on' => CairoDate::today(), 'courier_cost' => '45', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('courier_cost_account_id');
        $this->assertNull($order->fresh()->delivered_on);

        $this->post('/admin/orders/'.$order->id.'/status', ['status' => 'delivered', 'occurred_on' => CairoDate::today(), 'courier_cost' => '45', 'courier_cost_account_id' => $this->cash->id, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertNotNull($order->delivered_on);
        $this->assertSame(0, CustomerOrder::missingCourierCost()->count());
        $this->assertSame(500000 - 4500, app(BalanceService::class)->accountBalance($this->cash));
        // Customer paid 360 (300 + 60 shipping); Aramex charged 45: profit 315 before general expenses.
        $this->assertSame(36000 - 4500, app(OrderFinanceService::class)->profitability($order)['profit']);

        // Correcting it from the order form replaces the old entry instead of adding a second one.
        $finance = app(OrderFinanceService::class);
        $finance->setCourierCost($order, 5000, $this->cash->id, CairoDate::today());
        $this->assertSame(500000 - 5000, app(BalanceService::class)->accountBalance($this->cash));
        $this->assertSame(36000 - 5000, $finance->profitability($order->fresh())['profit']);
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }
}
