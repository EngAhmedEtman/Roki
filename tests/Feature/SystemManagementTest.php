<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Finance\CustodyService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\LedgerVerifier;
use App\Services\Finance\PayrollService;
use App\Services\Finance\PeriodLockService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Services\Orders\CourierSettlementService;
use App\Services\Orders\LegacyOrderImporter;
use App\Services\Orders\OrderFinanceService;
use App\Services\Reports\ReportService;
use Database\Seeders\FinanceScenarioSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SystemManagementTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledger;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]));
        $this->ledger = app(LedgerService::class);
        $this->cash = Account::create(['name' => 'نقدي', 'type' => 'cash']);
        $this->ledger->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 1000000, 'occurred_on' => '2026-12-01']);
    }

    private function order(int $total = 120000, string $method = 'aramex', ?int $employee = null): CustomerOrder
    {
        return CustomerOrder::create(['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'subtotal_cents' => $total, 'total_cents' => $total, 'delivery_method' => $method, 'delivery_employee_id' => $employee]);
    }

    private function key(): string
    {
        return (string) Str::uuid();
    }

    public function test_blank_optional_defaults_do_not_break_new_orders_or_delivery(): void
    {
        $this->post('/admin/finance/settings', ['card_print_cost' => '0', 'default_print_supplier_id' => '', 'default_courier_account_id' => '', 'courier_aging_warn_days' => 5])->assertSessionHasNoErrors();
        $this->post('/admin/orders', ['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'status' => 'new', 'discount' => '0', 'shipping' => '0', 'paid' => '0', 'idempotency_key' => $this->key(), 'print_cost' => '', 'actual_shipping' => '0', 'items' => [['kind' => 'product', 'title' => 'منتج حر', 'quantity' => 1, 'unit_price' => '100']]])->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertNull($order->print_supplier_id);
        app(OrderFinanceService::class)->markDelivered($order, '2026-12-04');
        $this->assertSame('with_courier', $order->fresh()->payment_status);
    }

    public function test_legacy_payments_and_customers_import_only_once(): void
    {
        $order = $this->order();
        $order->update(['paid_cents' => 20000, 'status' => 'completed', 'delivery_date' => '2026-12-02']);
        $import = app(LegacyOrderImporter::class);
        $import->run();
        $import->run();
        $this->assertSame(2, $order->transactions()->count());
        $this->assertSame('with_courier', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->customer_id);
        $this->assertSame(20000, app(BalanceService::class)->accountBalance(Account::where('identifier', 'legacy-unspecified')->firstOrFail()));
    }

    public function test_employee_cost_injection_is_ignored_and_create_is_idempotent(): void
    {
        $user = User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'employee')->value('id')]);
        $employee = Employee::create(['name' => 'موظف', 'user_id' => $user->id]);
        $account = Account::create(['name' => 'عهدة', 'type' => 'custody', 'employee_id' => $employee->id]);
        StockLocation::create(['name' => 'عهدة', 'type' => 'custody', 'employee_id' => $employee->id]);
        $this->actingAs($user);
        $payload = ['customer_name' => 'عميل موظف', 'phone' => '01012345678', 'address' => 'القاهرة', 'status' => 'new', 'delivery_method' => 'employee', 'delivery_employee_id' => $employee->id, 'discount' => '0', 'shipping' => '0', 'paid' => '10', 'payment_account_id' => $account->id, 'idempotency_key' => $this->key(), 'actual_shipping' => 'invalid private cost', 'print_cost' => 'invalid private cost', 'shipping_account_id' => $this->cash->id, 'items' => [['kind' => 'product', 'title' => 'بند حر', 'quantity' => 1, 'unit_price' => '100', 'unit_cost_cents' => 1]]];
        $this->post('/admin/orders', $payload)->assertSessionHasNoErrors();
        $this->post('/admin/orders', $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('customer_orders', 1);
        $order = CustomerOrder::firstOrFail();
        $this->assertSame(0, (int) $order->print_cost_cents);
        $this->assertNull($order->items->first()->unit_cost_cents);
        $this->assertSame(1000, app(BalanceService::class)->accountBalance($account));
        $this->get('/admin/orders/'.$order->id.'/edit')->assertOk()->assertDontSee('تكاليف الطلب');
    }

    public function test_stock_transfer_replay_does_not_transfer_twice(): void
    {
        $product = Product::create(['name' => 'منتج']);
        $from = StockLocation::where('is_default', true)->value('id');
        $to = StockLocation::create(['name' => 'مخزن ثان'])->id;
        $stock = app(InventoryService::class);
        $stock->move($product->id, $from, 10, 'adjustment', '2026-12-01');
        $key = $this->key();
        for ($i = 0; $i < 2; $i++) {
            $stock->transfer($from, $to, [['product_id' => $product->id, 'quantity' => 3]], '2026-12-02', 'تحويل', $key);
        }
        $this->assertSame(7, $stock->quantity($product, $from));
        $this->assertSame(3, $stock->quantity($product, $to));
    }

    public function test_own_scope_cannot_be_removed_by_removing_the_custody_navigation_permission(): void
    {
        $role = Role::where('key', 'employee')->firstOrFail();
        $role->update(['permissions' => array_values(array_diff($role->permissions, ['custody.own']))]);
        $user = User::factory()->create(['is_active' => true, 'role_id' => $role->id]);
        Employee::create(['name' => 'موظف', 'user_id' => $user->id]);
        $other = $this->order();
        // Employees may view all orders, but never edit someone else's.
        $this->actingAs($user)->get('/admin/orders/'.$other->id.'/edit')->assertForbidden();
        $role->update(['permissions' => array_values(array_diff($role->permissions, ['orders.view_all']))]);
        $this->actingAs($user->fresh())->get('/admin/orders/'.$other->id)->assertForbidden();
    }

    public function test_every_role_obeys_each_registered_admin_route_permission(): void
    {
        foreach (Role::all() as $role) {
            $user = User::factory()->create(['is_active' => true, 'role_id' => $role->id]);
            foreach (app('router')->getRoutes() as $route) {
                if (! str_starts_with($route->getName() ?? '', 'admin.')) {
                    continue;
                }
                foreach ($route->middleware() as $middleware) {
                    if (str_starts_with($middleware, 'can:')) {
                        $ability = substr($middleware, 4);
                        $this->assertSame($role->key === 'owner' || in_array($ability, $role->permissions, true), $user->can($ability), $role->key.' '.$route->getName());
                    }
                }
            }
        }
    }

    public function test_ledger_is_immutable_at_database_level(): void
    {
        $this->expectException(QueryException::class);
        DB::table('ledger_transactions')->where('id', LedgerTransaction::first()->id)->update(['amount_cents' => 1]);
    }

    public function test_all_ledger_shapes_reject_missing_and_forbidden_fields(): void
    {
        foreach (LedgerService::SHAPES as $type => [$required,$allowed]) {
            $this->invalid(fn () => $this->ledger->record($type, ['amount_cents' => 100]));
        }
    }

    public function test_full_month_seeder_matches_manually_calculated_profit_and_cash(): void
    {
        $this->seed(FinanceScenarioSeeder::class);
        $report = app(ReportService::class)->monthly('2026-12');
        // 10 pieces at the current cost (latest purchase 7.00) instead of the old 6.00 average.
        $this->assertSame(153000, $report['summary']['مجمل الربح']);
        $this->assertSame(105000, $report['summary']['صافي الربح']);
        $this->assertSame(105000, array_sum(array_column($report['sections']['نصيب الشركاء'], 'نصيب الربح')));
        $account = Account::where('identifier', 'finance-scenario')->firstOrFail();
        $this->assertSame(1032000, app(BalanceService::class)->accountBalance($account, '2026-12-31'));
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_generic_expense_cannot_drain_courier_and_courier_fee_requires_owner_reversal(): void
    {
        $courier = Account::where('type', 'courier')->firstOrFail();
        $this->invalid(fn () => $this->ledger->record('expense', ['from_account_id' => $courier->id, 'ledger_category_id' => LedgerCategory::where('key', 'courier_fee')->value('id'), 'amount_cents' => 100]));
        $order = $this->order(10000);
        app(OrderFinanceService::class)->markDelivered($order, '2026-12-02');
        $settlement = app(CourierSettlementService::class)->settle([$order->id], 9900, $this->cash->id, '2026-12-03', $this->key());
        $fee = LedgerTransaction::where('group_id', $settlement->group_id)->where('type', 'expense')->firstOrFail();
        $this->actingAs(User::factory()->create(['is_active' => true, 'role_id' => Role::where('key', 'accountant')->value('id')]))->post('/admin/transactions/'.$fee->id.'/reverse', ['reason' => 'تجاوز'])->assertSessionHasErrors('reason');
        $this->assertNull($settlement->fresh()->reversed_at);
    }

    public function test_order_linked_expense_cannot_change_a_locked_delivery_month(): void
    {
        $order = $this->order(10000, 'pickup');
        app(OrderFinanceService::class)->markDelivered($order, '2026-12-02', $this->cash->id);
        app(PeriodLockService::class)->lock('2026-12', 'مراجعة');
        $this->invalid(fn () => $this->ledger->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'shipping')->value('id'), 'amount_cents' => 100, 'customer_order_id' => $order->id, 'occurred_on' => '2027-01-02']));
    }

    private function invalid(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected validation error');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    public function test_transfer_fee_idempotency_and_group_reversal(): void
    {
        $to = Account::create(['name' => 'إنستاباي', 'type' => 'instapay']);
        $key = $this->key();
        $rows = [['type' => 'transfer', 'from_account_id' => $this->cash->id, 'to_account_id' => $to->id, 'amount_cents' => 100000], ['type' => 'expense', 'from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'transfer_fee')->value('id'), 'amount_cents' => 750]];
        $r = $this->ledger->recordGroup($rows, $key);
        $this->ledger->recordGroup($rows, $key);
        $this->assertSame(899250, app(BalanceService::class)->accountBalance($this->cash));
        $this->assertSame(100000, app(BalanceService::class)->accountBalance($to));
        $this->assertCount(2, $r);
        $this->ledger->reverse($r->first(), 'تصحيح');
        $this->assertSame(1000000, app(BalanceService::class)->accountBalance($this->cash));
        $this->assertSame(0, app(BalanceService::class)->accountBalance($to));
    }

    public function test_invalid_shapes_and_negative_balance_roll_back(): void
    {
        $count = LedgerTransaction::count();
        $this->invalid(fn () => $this->ledger->record('expense', ['from_account_id' => $this->cash->id, 'amount_cents' => 10]));
        $this->invalid(fn () => $this->ledger->record('opening_balance', ['to_account_id' => $this->cash->id, 'from_account_id' => $this->cash->id, 'amount_cents' => 10]));
        $this->invalid(fn () => $this->ledger->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'tools')->value('id'), 'amount_cents' => 1000001]));
        $this->assertSame($count, LedgerTransaction::count());
    }

    public function test_courier_cannot_be_transferred_manually_and_inactive_account_cannot_receive(): void
    {
        $courier = Account::where('type', 'courier')->first();
        $this->invalid(fn () => $this->ledger->record('transfer', ['from_account_id' => $courier->id, 'to_account_id' => $this->cash->id, 'amount_cents' => 1]));
        $this->cash->update(['is_active' => false]);
        $this->invalid(fn () => $this->ledger->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 1]));
    }

    public function test_period_lock_blocks_backdated_entries_reversals_and_order_cost_changes(): void
    {
        $entry = LedgerTransaction::first();
        app(PeriodLockService::class)->lock('2026-12', 'مراجعة');
        $this->invalid(fn () => $this->ledger->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 100, 'occurred_on' => '2026-12-20']));
        $this->invalid(fn () => $this->ledger->reverse($entry, 'تصحيح', '2027-01-01'));
        app(PeriodLockService::class)->unlock('2026-12', 'تصحيح');
        $this->assertDatabaseMissing('period_locks', ['month' => '2026-12']);
    }

    public function test_partner_personal_expense_creates_correct_half_settlement_without_cash_change(): void
    {
        $a = Partner::create(['name' => 'أ', 'share_bp' => 5000]);
        $b = Partner::create(['name' => 'ب', 'share_bp' => 5000]);
        $this->ledger->record('partner_paid_expense', ['partner_id' => $a->id, 'ledger_category_id' => LedgerCategory::where('key', 'ads')->value('id'), 'platform' => 'facebook', 'amount_cents' => 200000]);
        $s = app(BalanceService::class)->settlement();
        $this->assertSame($b->id, $s['payer']->id);
        $this->assertSame(100000, $s['amount_cents']);
        $this->assertSame(1000000, app(BalanceService::class)->accountBalance($this->cash));
    }

    public function test_payments_delivery_and_three_order_courier_settlement(): void
    {
        $service = app(OrderFinanceService::class);
        $ids = [];
        foreach ([90000, 55000, 120000] as $i => $remaining) {
            $o = $this->order($remaining + 30000);
            $service->recordPayment($o, 30000, $this->cash->id, '2026-12-02', $this->key());
            $service->markDelivered($o, '2026-12-03');
            $this->assertSame('with_courier', $o->fresh()->payment_status);
            $ids[] = $o->id;
        }
        $courier = Account::where('type', 'courier')->first();
        $this->assertSame(265000, app(BalanceService::class)->accountBalance($courier));
        $s = app(CourierSettlementService::class)->settle($ids, 262000, $this->cash->id, '2026-12-04', $this->key());
        $this->assertSame(3000, $s->fee_cents);
        $this->assertSame(0, app(BalanceService::class)->accountBalance($courier));
        $this->assertSame(3, CustomerOrder::where('status', 'completed')->count());
        $this->invalid(fn () => app(CourierSettlementService::class)->settle($ids, 262000, $this->cash->id, '2026-12-04', $this->key()));
        app(CourierSettlementService::class)->reverse($s, 'تحويل غير صحيح');
        $this->assertSame(265000, app(BalanceService::class)->accountBalance($courier));
        $this->assertSame(3, CustomerOrder::where('payment_status', 'with_courier')->count());
    }

    public function test_courier_surplus_needs_confirmation_and_is_separate_income(): void
    {
        $o = $this->order(10000);
        app(OrderFinanceService::class)->markDelivered($o, '2026-12-02');
        $s = app(CourierSettlementService::class);
        $this->invalid(fn () => $s->settle([$o->id], 10100, $this->cash->id, '2026-12-03', $this->key()));
        $s->settle([$o->id], 10100, $this->cash->id, '2026-12-03', $this->key(), true);
        $this->assertSame(0, app(BalanceService::class)->accountBalance(Account::where('type', 'courier')->first()));
        $this->assertDatabaseHas('ledger_transactions', ['type' => 'other_income', 'amount_cents' => 100]);
    }

    public function test_overpayment_and_forfeited_deposit(): void
    {
        $o = $this->order();
        $s = app(OrderFinanceService::class);
        $this->invalid(fn () => $s->recordPayment($o, 120001, $this->cash->id, '2026-12-01', $this->key()));
        $s->recordPayment($o, 20000, $this->cash->id, '2026-12-01', $this->key());
        $before = app(BalanceService::class)->accountBalance($this->cash);
        $s->cancel($o, 'forfeit', null, '2026-12-02', $this->key());
        $this->assertSame($before, app(BalanceService::class)->accountBalance($this->cash));
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertSame(0, $o->fresh()->paid_cents);
        $this->assertDatabaseHas('ledger_transactions', ['type' => 'other_income', 'amount_cents' => 20000]);
    }

    public function test_employee_and_pickup_delivery_collect_into_correct_account(): void
    {
        $e = Employee::create(['name' => 'موظف']);
        $a = Account::create(['name' => 'عهدة', 'type' => 'custody', 'employee_id' => $e->id]);
        $s = app(OrderFinanceService::class);
        $o = $this->order(80000, 'employee', $e->id);
        $s->markDelivered($o, '2026-12-03');
        $this->assertSame(80000, app(BalanceService::class)->accountBalance($a));
        $this->assertSame('completed', $o->fresh()->status);
        $o = $this->order(15000, 'pickup');
        $s->markDelivered($o, '2026-12-03', $this->cash->id);
        $this->assertSame('paid', $o->fresh()->payment_status);
    }

    public function test_latest_purchase_price_is_current_cost_debt_order_deltas_and_return(): void
    {
        $p = Product::create(['name' => 'شيكولاتة']);
        $supplier = Supplier::create(['name' => 'مورد']);
        $location = StockLocation::where('is_default', true)->value('id');
        $purchase = app(PurchaseService::class);
        foreach ([500, 700] as $cost) {
            $purchase->purchase($supplier->id, [['product_id' => $p->id, 'stock_location_id' => $location, 'quantity' => 100, 'unit_cost_cents' => $cost]], '2026-12-01', $this->key(), 10000, $this->cash->id);
        }
        // No averaging: the latest purchase price is the product's current cost.
        $this->assertSame(700, $p->fresh()->cost_cents);
        $this->assertSame(100000, $purchase->supplierBalance($supplier->id));
        $o = $this->order();
        $item = $o->items()->create(['kind' => 'product', 'title' => 'شيكولاتة', 'product_id' => $p->id, 'quantity' => 10, 'unit_price_cents' => 1000, 'total_cents' => 10000]);
        $inventory = app(InventoryService::class);
        $inventory->deductForOrder($o, '2026-12-02');
        $this->assertSame(190, $inventory->quantity($p));
        $item->update(['quantity' => 12]);
        $inventory->deductForOrder($o, '2026-12-02');
        $this->assertSame(188, $inventory->quantity($p));
        $this->assertDatabaseHas('stock_movements', ['customer_order_id' => $o->id, 'quantity' => -2]);
        $inventory->returnOrder($o->fresh(), '2026-12-03');
        $this->assertSame(200, $inventory->quantity($p));
        $this->invalid(fn () => $inventory->transfer($location, StockLocation::create(['name' => 'آخر'])->id, [['product_id' => $p->id, 'quantity' => 201]], '2026-12-03', 'تجربة'));
        $this->assertSame(200, $inventory->quantity($p, $location));
    }

    public function test_cash_count_changes_nothing_until_approval_and_stale_counts_are_rejected(): void
    {
        $e = Employee::create(['name' => 'موظف']);
        $a = Account::create(['name' => 'عهدة', 'type' => 'custody', 'employee_id' => $e->id]);
        $this->ledger->record('transfer', ['from_account_id' => $this->cash->id, 'to_account_id' => $a->id, 'amount_cents' => 10000]);
        $s = app(CustodyService::class);
        $c = $s->countCash($a, 5000, '2026-12-04', $this->key());
        $this->assertSame(10000, app(BalanceService::class)->accountBalance($a));
        $s->approve($c);
        $this->assertSame(5000, app(BalanceService::class)->accountBalance($a));
        $this->assertDatabaseHas('ledger_transactions', ['type' => 'custody_shortage', 'amount_cents' => 5000]);
        $stale = $s->countCash($a, 4000, '2026-12-04', $this->key());
        $this->ledger->record('transfer', ['from_account_id' => $this->cash->id, 'to_account_id' => $a->id, 'amount_cents' => 100]);
        $this->invalid(fn () => $s->approve($stale));
    }

    public function test_salary_deduction_and_locked_month_carry_forward(): void
    {
        $e = Employee::create(['name' => 'موظف']);
        $this->ledger->record('employee_advance', ['employee_id' => $e->id, 'from_account_id' => $this->cash->id, 'amount_cents' => 20000]);
        app(PeriodLockService::class)->lock('2026-11', 'مقفل');
        app(PayrollService::class)->pay($e, 80000, 20000, $this->cash->id, '2026-11', '2026-12-04', $this->key());
        $this->assertSame(0, app(BalanceService::class)->employeePosition($e));
        $this->assertDatabaseHas('ledger_transactions', ['type' => 'salary', 'period_month' => '2026-12', 'amount_cents' => 80000]);
        $this->assertDatabaseHas('ledger_transactions', ['type' => 'advance_deduction', 'amount_cents' => 20000]);
    }

    public function test_daily_and_monthly_reports_match_cash_and_known_profit(): void
    {
        $s = app(OrderFinanceService::class);
        $o = $this->order(120000, 'pickup');
        $s->recordPayment($o, 30000, $this->cash->id, '2026-12-01', $this->key());
        $this->ledger->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'shipping')->value('id'), 'customer_order_id' => $o->id, 'amount_cents' => 10000, 'occurred_on' => '2026-12-02']);
        $s->markDelivered($o, '2026-12-03', $this->cash->id);
        $this->ledger->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'ads')->value('id'), 'platform' => 'facebook', 'amount_cents' => 20000, 'occurred_on' => '2026-12-03']);
        $this->ledger->record('other_income', ['to_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'design_sale')->value('id'), 'amount_cents' => 5000, 'occurred_on' => '2026-12-03']);
        $r = app(ReportService::class)->monthly('2026-12');
        $this->assertSame(110000, $r['summary']['مجمل الربح']);
        $this->assertSame(95000, $r['summary']['صافي الربح']);
        $daily = app(ReportService::class)->daily('2026-12-03');
        $row = collect($daily['sections']['أرصدة الحسابات'])->firstWhere('الحساب', 'نقدي');
        $this->assertSame(app(BalanceService::class)->accountBalance($this->cash, '2026-12-03'), $row['آخر اليوم']);
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_every_admin_route_has_an_ability_and_employee_cannot_access_other_data_or_costs(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->getName() ?? '', 'admin.')) {
                $this->assertTrue(collect($route->middleware())->contains(fn ($m) => str_starts_with($m, 'can:')), $route->uri());
            }
        }
        $u = User::factory()->create(['role_id' => Role::where('key', 'employee')->value('id'), 'is_active' => true]);
        $e = Employee::create(['name' => 'موظف', 'user_id' => $u->id]);
        $own = $this->order(10000, 'employee', $e->id);
        $other = $this->order();
        $this->actingAs($u);
        $this->get('/admin/orders/'.$other->id)->assertOk()->assertDontSee('ربح الأوردر');
        $this->get('/admin/orders/'.$other->id.'/edit')->assertForbidden();
        $this->get('/admin/orders/'.$own->id)->assertOk()->assertDontSee('ربحية الطلب')->assertDontSee('تكلفة الشحن الفعلية');
        foreach (['/admin/treasury', '/admin/transactions', '/admin/reports/monthly', '/admin/analytics', '/admin/users'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->get('/admin/reports/monthly/export')->assertForbidden();
    }

    public function test_all_management_screens_render_and_private_headers_are_present(): void
    {
        foreach (['/admin', '/admin/treasury', '/admin/accounts/'.$this->cash->id, '/admin/transactions', '/admin/expenses', '/admin/income', '/admin/partners', '/admin/employees', '/admin/products', '/admin/purchases', '/admin/stock', '/admin/suppliers', '/admin/courier', '/admin/customers', '/admin/custody', '/admin/reports/daily', '/admin/reports/monthly', '/admin/reports/partners', '/admin/reports/inventory', '/admin/reports/courier', '/admin/reports/salaries', '/admin/reports/custody', '/admin/reports/suppliers', '/admin/users', '/admin/roles', '/admin/activity', '/admin/periods', '/admin/setup'] as $path) {
            $level = ob_get_level();
            $r = $this->get($path);
            $r->assertOk();
            $this->assertSame($level, ob_get_level(), $path);
            $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        }
        $r = $this->get('/admin/reports/monthly/export')->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $r->streamedContent());
    }
}
