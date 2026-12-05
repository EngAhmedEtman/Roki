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

    public function test_costs_are_only_what_is_typed_on_the_order_and_missing_ones_are_flagged(): void
    {
        $box = Product::create(['name' => 'بوكس', 'unit' => 'قطعة', 'track_stock' => true, 'cost_cents' => 15000]);
        $ribbon = Product::create(['name' => 'شريطة', 'unit' => 'قطعة', 'track_stock' => false, 'cost_cents' => 200]);
        $this->post('/admin/orders', $this->payload([
            ['kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => ''],
            ['kind' => 'design', 'title' => 'كارت', 'quantity' => 50, 'unit_price' => '2', 'unit_cost' => ''],
        ], ['supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '']]]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $finance = app(OrderFinanceService::class);

        // Nothing comes from the products page or the settings: both lines are missing a cost.
        $p = $finance->profitability($order);
        $this->assertSame([0, 0, 0, 2], [$p['products'], $p['printing'], $p['supplies'], $p['missing']]);
        $this->assertSame(1, CustomerOrder::missingItemCost()->count());
        $this->assertContains('طلبات فيها بنود من غير تكلفة', array_column(app(AttentionService::class)->forUser($this->owner), 'label'));
        $this->get('/admin/orders?no_cost=1')->assertOk()->assertSee($order->code);
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('بند من غير تكلفة');

        // Typed on this order: cost and sale of every line.
        $item = $order->items()->orderBy('position')->get();
        $this->put('/admin/orders/'.$order->id, $this->payload([
            ['id' => $item[0]->id, 'kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => '180'],
            ['id' => $item[1]->id, 'kind' => 'design', 'title' => 'كارت', 'quantity' => 50, 'unit_price' => '2', 'unit_cost' => '2.5'],
        ], ['version' => $order->version, 'supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '3']], 'actual_shipping' => '45', 'shipping_account_id' => $this->cash->id]))->assertSessionHasNoErrors();
        $p = $finance->profitability($order->fresh());
        $this->assertSame([18000, 12500, 600, 0], [$p['products'], $p['printing'], $p['supplies'], $p['missing']]);
        $this->assertNull($order->print_supplier_id, 'No print shop: the print cost still counts.');
        $this->assertSame(0, CustomerOrder::missingItemCost()->count());
        // The customer pays 300 + 100 + 60 shipping = 460; Aramex takes 45.
        $this->assertSame(46000 - 18000 - 12500 - 600 - 4500, $p['profit']);

        // The products page cost is not linked: changing it or using the stock keeps the typed cost.
        $box->update(['cost_cents' => 99900]);
        $finance->markDelivered($order->fresh(), CairoDate::today());
        $this->assertSame(18000, $order->items()->where('kind', 'product')->first()->unit_cost_cents);
        $month = app(ReportService::class)->monthly(substr(CairoDate::today(), 0, 7))['summary'];
        $this->assertSame(18000, $month['تكلفة المنتجات']);
        $this->assertSame(12500, $month['الطباعة']);
        $this->assertSame(46000 - 18000 - 12500 - 600 - 4500, $month['مجمل الربح']);
        $this->assertSame([], app(LedgerVerifier::class)->errors());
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

    public function test_the_case_counts_stock_to_buy_and_supplier_debt_in_the_money(): void
    {
        $box = Product::create(['name' => 'بوكس', 'unit' => 'قطعة', 'track_stock' => true, 'cost_cents' => 15000]);
        $ribbon = Product::create(['name' => 'شريطة', 'unit' => 'قطعة', 'track_stock' => true, 'cost_cents' => 0]);
        // Bought 10 ribbons on credit for 50: owed to the supplier, already in stock.
        app(\App\Services\Inventory\PurchaseService::class)->purchase(Supplier::create(['name' => 'مورد'])->id, [['product_id' => $ribbon->id, 'stock_location_id' => app(\App\Services\Inventory\InventoryService::class)->defaultLocation(), 'quantity' => 10, 'unit_cost_cents' => 500]], '2026-12-02', (string) Str::uuid());
        $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'product_id' => $box->id, 'quantity' => 2, 'unit_price' => '300', 'unit_cost' => '150']], ['supplies_present' => '1', 'supplies' => [['product_id' => $ribbon->id, 'quantity' => 2, 'unit_cost' => '5']]]))->assertSessionHasNoErrors();

        $report = app(ReportService::class)->forecast(substr(CairoDate::today(), 0, 7), 4500, 0);
        $cash = collect($report['sections']['هيبقى معاك كام فلوس؟'])->pluck('المبلغ', 'البند');
        $this->assertSame(-30000, $cash['− بضاعة ناقصة لازم تشتريها للأوردرات'], 'Two boxes are missing; the ribbons are on hand.');
        $this->assertSame(-5000, $cash['− عليك للموردين والمطابع']);
        // Order: 600 + 60 shipping = 660; costs: boxes 300, ribbons 2 × 5, Aramex 45.
        $this->assertSame(66000 - 30000 - 1000 - 4500, $report['summary']['ربح الأوردرات المفتوحة']);
        $this->assertSame(500000 + 66000 - 4500 - 30000 - 5000, $report['summary']['الفلوس اللي هتبقى معاك']);
    }

    public function test_only_the_owner_edits_costs_and_can_fix_them_after_delivery(): void
    {
        $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'quantity' => 2, 'unit_price' => '300', 'unit_cost' => '100']]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $finance = app(OrderFinanceService::class);
        $finance->markDelivered($order, CairoDate::today());
        $order->refresh();
        $item = $order->items()->first();

        // An accountant sees costs but can't change them, from the page or from the edit form.
        $accountant = User::factory()->create(['role_id' => Role::where('key', 'accountant')->value('id'), 'is_active' => true]);
        $this->actingAs($accountant)->post('/admin/orders/'.$order->id.'/costs', ['items' => [$item->id => '1']])->assertForbidden();
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('ربح الأوردر')->assertDontSee('تعديل التكاليف');
        $this->assertSame(10000, $item->fresh()->unit_cost_cents);

        // The owner fixes a mistake after delivery, including what Aramex took.
        $this->actingAs($this->owner)->get('/admin/orders/'.$order->id)->assertOk()->assertSee('تعديل التكاليف');
        $this->post('/admin/orders/'.$order->id.'/costs', ['items' => [$item->id => '120'], 'courier_cost' => '50', 'courier_cost_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $this->assertSame(12000, $item->fresh()->unit_cost_cents);
        // 600 + 60 shipping from the customer − 240 cost − 50 Aramex.
        $this->assertSame(66000 - 24000 - 5000, $finance->profitability($order->fresh())['profit']);
        $this->assertSame(66000 - 24000 - 5000, app(ReportService::class)->monthly(substr(CairoDate::today(), 0, 7))['summary']['مجمل الربح']);
        // Fixing the Aramex amount again replaces it.
        $this->post('/admin/orders/'.$order->id.'/costs', ['items' => [$item->id => '120'], 'courier_cost' => '40', 'courier_cost_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $this->assertSame(500000 - 4000, app(BalanceService::class)->accountBalance($this->cash));
        // The delivered order still opens and saves from the edit form.
        $this->get('/admin/orders/'.$order->id.'/edit')->assertOk()->assertSee('مكلفني القطعة');
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_shipping_cost_leaves_the_account_only_when_the_order_ships_and_early_charges_are_refunded(): void
    {
        $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => '300', 'unit_cost' => '100']], ['actual_shipping' => '45', 'shipping_account_id' => $this->cash->id]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $finance = app(OrderFinanceService::class);
        $balances = app(BalanceService::class);

        // Typed, counted in the order's profit, but nothing has left the account yet.
        $this->assertSame(500000, $balances->accountBalance($this->cash));
        $this->assertSame(4500, $order->courier_cost_cents);
        $this->assertSame(36000 - 10000 - 4500, $finance->profitability($order)['profit']);
        $this->get('/admin/orders/'.$order->id)->assertOk()->assertSee('لما تعلّم الأوردر');

        // Shipping pays it.
        $this->post('/admin/orders/'.$order->id.'/status', ['status' => 'shipped', 'occurred_on' => CairoDate::today(), 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(500000 - 4500, $balances->accountBalance($this->cash));
        $this->assertSame(36000 - 10000 - 4500, $finance->profitability($order->fresh())['profit'], 'Counted once after paying.');

        // An order charged the old way before shipping gets its money back.
        $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'كارت', 'quantity' => 1, 'unit_price' => '100', 'unit_cost' => '10']]))->assertSessionHasNoErrors();
        $early = CustomerOrder::latest('id')->firstOrFail();
        app(LedgerService::class)->record('expense', ['customer_order_id' => $early->id, 'ledger_category_id' => \App\Models\LedgerCategory::where('key', 'shipping')->value('id'), 'from_account_id' => $this->cash->id, 'amount_cents' => 6000, 'occurred_on' => CairoDate::today()]);
        $this->assertSame(500000 - 4500 - 6000, $balances->accountBalance($this->cash));
        $this->assertSame(1, $finance->planExistingCourierCosts());
        $this->assertSame(500000 - 4500, $balances->accountBalance($this->cash));
        $this->assertSame(6000, $early->fresh()->courier_cost_cents);
        $this->assertSame(4500, $order->fresh()->courier_cost_cents, 'Shipped orders keep their payment.');
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_orders_profit_report_by_period_all_last_and_chosen_orders(): void
    {
        $finance = app(OrderFinanceService::class);
        $today = CairoDate::today();
        // A: 300 + 60 − 100 = 260.  B: 500 + 60 − 200 = 360.  C: open, 200 + 60 − 50 = 210.  D: delivered, cost never typed.
        foreach ([['300', '100'], ['500', '200'], ['200', '50'], ['400', '']] as [$price, $cost]) {
            $this->post('/admin/orders', $this->payload([['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => $price, 'unit_cost' => $cost]]))->assertSessionHasNoErrors();
        }
        [$a, $b, $c, $d] = CustomerOrder::orderBy('id')->get()->all();
        foreach ([$a, $b, $d] as $order) {
            $finance->markDelivered($order, $today);
        }
        // A printing bill booked as a general expense on top of the orders' own print costs.
        app(LedgerService::class)->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => \App\Models\LedgerCategory::where('key', 'printing')->value('id'), 'amount_cents' => 5000, 'occurred_on' => $today]);
        $reports = app(ReportService::class);

        $period = $reports->ordersProfit(['scope' => 'period', 'from' => substr($today, 0, 8).'01', 'to' => $today]);
        $this->assertSame(3, $period['summary']['عدد الأوردرات']);
        $this->assertSame(26000 + 36000 + 46000, $period['summary']['ربح الأوردرات']);
        $this->assertSame(26000 + 36000 + 46000 - 5000, $period['summary']['صافي الربح في الفترة']);
        $this->assertCount(2, $period['warnings'], 'Missing cost and the general printing expense are both flagged.');

        $this->assertSame(26000 + 36000, $reports->ordersProfit(['scope' => 'orders', 'orders' => $a->code.', '.$b->id])['summary']['ربح الأوردرات']);
        $this->assertSame(26000 + 36000 + 21000, $reports->ordersProfit(['scope' => 'orders', 'orders' => $a->id.'-'.$c->id])['summary']['ربح الأوردرات']);
        $this->assertSame(46000, $reports->ordersProfit(['scope' => 'last', 'last' => 1])['summary']['ربح الأوردرات'], 'Last delivered one.');
        $all = $reports->ordersProfit(['scope' => 'all', 'include_open' => true]);
        $this->assertSame(4, $all['summary']['عدد الأوردرات']);
        $this->assertSame(26000 + 36000 + 21000 + 46000, $all['summary']['ربح الأوردرات']);

        // The monthly report flags the same problems.
        $this->assertCount(2, $reports->monthly(substr($today, 0, 7))['warnings']);

        foreach (['', '?scope=all&include_open=1', '?scope=last&last=2', '?scope=orders&orders=1,2'] as $query) {
            $this->get('/admin/reports/orders'.$query)->assertOk()->assertSee('ربح كل أوردر');
        }
        $this->get('/admin/reports')->assertOk()->assertSee('أرباح الأوردرات');
        Employee::create(['name' => 'موظف', 'monthly_salary_cents' => 100000]);
        $this->get('/admin/reports/salaries')->assertOk()->assertSee('عمولات اتصرفت');
        $this->get('/admin/reports/monthly')->assertOk()->assertSee('بتتخصم مرتين');
    }
}
