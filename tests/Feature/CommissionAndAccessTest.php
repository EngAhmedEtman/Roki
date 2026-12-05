<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\LedgerVerifier;
use App\Services\Orders\CommissionService;
use App\Services\Orders\OrderFinanceService;
use App\Services\Reports\ReportService;
use App\Support\CairoDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommissionAndAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Account $cash;

    private Account $instapay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['role_id' => Role::where('key', 'owner')->value('id'), 'is_active' => true]);
        $this->actingAs($this->owner);
        $this->cash = Account::create(['name' => 'نقدي', 'type' => 'cash']);
        $this->instapay = Account::create(['name' => 'إنستاباي المالك', 'type' => 'instapay']);
        app(LedgerService::class)->record('opening_balance', ['to_account_id' => $this->cash->id, 'amount_cents' => 500000, 'occurred_on' => '2026-12-01']);
        app(LedgerService::class)->record('opening_balance', ['to_account_id' => $this->instapay->id, 'amount_cents' => 777700, 'occurred_on' => '2026-12-01']);
    }

    private function salesEmployee(array $commission = ['commission_type' => 'percent', 'commission_value' => '10', 'commission_schedule' => 'monthly']): array
    {
        $user = User::factory()->create(['role_id' => Role::where('key', 'employee')->value('id'), 'is_active' => true]);
        $this->post('/admin/employees', ['name' => 'سارة', 'is_active' => '1'] + $commission)->assertSessionHasNoErrors();
        $employee = Employee::where('name', 'سارة')->firstOrFail();
        $employee->update(['user_id' => $user->id]);

        return [$user, $employee];
    }

    private function orderPayload(array $extra = []): array
    {
        return $extra + ['customer_name' => 'عميل', 'phone' => '01012345678', 'address' => 'القاهرة', 'status' => 'new', 'discount' => '50', 'shipping' => '60', 'paid' => '0', 'actual_shipping' => '0', 'delivery_method' => 'aramex', 'idempotency_key' => (string) Str::uuid(), 'items' => [['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => '1050']]];
    }

    public function test_movements_on_the_last_day_of_a_range_are_listed_and_counted(): void
    {
        $today = CairoDate::today();
        app(LedgerService::class)->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'expense_other')->value('id'), 'amount_cents' => 1234, 'occurred_on' => $today, 'notes' => 'مصروف النهارده']);
        $this->get('/admin/accounts/'.$this->cash->id)->assertOk()->assertSee('مصروف النهارده')->assertDontSee('لا توجد حركات');
        $this->get('/admin/expenses')->assertOk()->assertSee('مصروف النهارده');

        $last = '2026-12-31';
        app(LedgerService::class)->record('expense', ['from_account_id' => $this->cash->id, 'ledger_category_id' => LedgerCategory::where('key', 'expense_other')->value('id'), 'amount_cents' => 5000, 'occurred_on' => $last]);
        $this->assertSame(1234 + 5000, app(ReportService::class)->monthly('2026-12')['summary']['المصروفات العامة']);
        $this->get('/admin/accounts/'.$this->cash->id.'?from=2026-12-01&to='.$last)->assertOk()->assertSee('31/12/2026');
    }

    public function test_employee_records_deposit_to_company_account_without_seeing_any_balance(): void
    {
        [$user, $employee] = $this->salesEmployee();
        $this->actingAs($user);

        $form = $this->get('/admin/orders/create')->assertOk();
        $form->assertSee('إنستاباي المالك')->assertDontSee('7,777')->assertDontSee('5,000')->assertDontSee('data-balance', false);

        $this->post('/admin/orders', $this->orderPayload(['paid' => '300', 'payment_account_id' => $this->instapay->id]))->assertSessionHasNoErrors();
        $order = CustomerOrder::firstOrFail();
        $this->assertSame($employee->id, $order->sales_employee_id);
        $this->assertSame('aramex', $order->delivery_method, 'An order taker is no longer forced to deliver themselves.');
        $this->assertSame(30000, $order->paid_cents);
        $this->assertSame(777700 + 30000, app(BalanceService::class)->accountBalance($this->instapay));

        $this->get('/admin/orders/'.$order->id)->assertOk()->assertDontSee('7,777')->assertDontSee('ربحية الطلب');
        $this->get('/admin/orders')->assertOk()->assertSee($order->code);
        foreach (['/admin/treasury', '/admin/expenses', '/admin/transactions', '/admin/accounts/'.$this->instapay->id, '/admin/reports', '/admin/reports/forecast', '/admin/employees'] as $path) {
            $this->get($path)->assertForbidden();
        }
        // Another employee's custody can't receive this employee's customer money.
        $other = Account::create(['name' => 'عهدة غيره', 'type' => 'custody', 'employee_id' => Employee::create(['name' => 'تاني'])->id]);
        $this->post('/admin/orders/'.$order->id.'/payments', ['amount' => '10', 'account_id' => $other->id, 'occurred_on' => CairoDate::today(), 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_employee_sees_all_orders_without_costs_and_only_acts_on_their_own(): void
    {
        [$user, $employee] = $this->salesEmployee();
        // The owner's order, with a typed cost and a planned courier cost.
        $this->post('/admin/orders', $this->orderPayload(['customer_name' => 'عميل المالك', 'actual_shipping' => '45', 'shipping_account_id' => $this->cash->id, 'items' => [['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => '1050', 'unit_cost' => '333']]]))->assertSessionHasNoErrors();
        $owners = CustomerOrder::firstOrFail();

        $this->actingAs($user);
        $this->post('/admin/orders', $this->orderPayload(['customer_name' => 'عميل سارة', 'items' => [['kind' => 'product', 'title' => 'بوكس', 'quantity' => 1, 'unit_price' => '900', 'unit_cost' => '10']]]))->assertSessionHasNoErrors();
        $mine = CustomerOrder::latest('id')->firstOrFail();
        $this->assertNull($mine->items()->first()->unit_cost_cents, 'An employee cannot type a cost.');

        // All orders are listed and viewable, with no cost or profit anywhere.
        $this->get('/admin/orders')->assertOk()->assertSee('عميل المالك')->assertSee('عميل سارة');
        $page = $this->get('/admin/orders/'.$owners->id)->assertOk()->assertSee('عميل المالك');
        foreach (['333', 'ربح الأوردر', 'تعديل التكاليف', 'شركة الشحن', '/admin/orders/'.$owners->id.'/edit', 'data-modal-open="order-status"', 'data-modal-open="order-payment"'] as $hidden) {
            $page->assertDontSee($hidden, false);
        }
        $this->get('/admin/orders/'.$mine->id)->assertOk()->assertSee('/admin/orders/'.$mine->id.'/edit', false)->assertDontSee('ربح الأوردر');
        $this->get('/admin/orders/'.$mine->id.'/edit')->assertOk()->assertDontSee('مكلفني القطعة')->assertDontSee('شركة الشحن هتاخد مني');

        // Someone else's order is view only.
        $this->get('/admin/orders/'.$owners->id.'/edit')->assertForbidden();
        $this->post('/admin/orders/'.$owners->id.'/status', ['status' => 'ready', 'occurred_on' => CairoDate::today()])->assertForbidden();
        $this->post('/admin/orders/'.$owners->id.'/payments', ['amount' => '10', 'account_id' => $this->cash->id, 'occurred_on' => CairoDate::today(), 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->post('/admin/orders/'.$mine->id.'/costs', ['items' => [$mine->items()->first()->id => '10']])->assertForbidden();

        // Without the permission the employee is back to their own orders.
        $role = Role::where('key', 'employee')->firstOrFail();
        $role->update(['permissions' => array_values(array_diff($role->permissions, ['orders.view_all']))]);
        $this->actingAs($user->fresh());
        $this->get('/admin/orders')->assertOk()->assertSee('عميل سارة')->assertDontSee('عميل المالك');
        $this->get('/admin/orders/'.$owners->id)->assertForbidden();

        // The owner then adds the cost and sees the profit.
        $this->actingAs($this->owner);
        $this->post('/admin/orders/'.$mine->id.'/costs', ['items' => [$mine->items()->first()->id => '400']])->assertSessionHasNoErrors();
        // Customer pays 900 - 50 discount + 60 shipping; cost 400; 10% commission on 850.
        $this->assertSame(91000 - 40000 - 8500, app(OrderFinanceService::class)->profitability($mine->fresh())['profit']);
    }

    public function test_commission_is_earned_on_delivery_payable_by_schedule_and_counted_once_in_profit(): void
    {
        [$user, $employee] = $this->salesEmployee();
        $this->actingAs($user);
        $this->post('/admin/orders', $this->orderPayload())->assertSessionHasNoErrors();
        $this->post('/admin/orders', $this->orderPayload(['discount' => '0']))->assertSessionHasNoErrors();
        [$first, $second] = CustomerOrder::orderBy('id')->get()->all();
        $this->actingAs($this->owner);
        $commissions = app(CommissionService::class);

        // Nothing is earned before delivery.
        $this->assertNull($first->fresh()->commission_cents);
        $this->assertSame(0, $commissions->position($employee)['earned']);

        // 10% of the order value after discount, without shipping: (1050 - 50) * 10% = 100.
        app(OrderFinanceService::class)->markDelivered($first, '2026-12-02');
        $this->assertSame(10000, $first->fresh()->commission_cents);
        // A later rate change does not rewrite a delivered order.
        $employee->update(['commission_value' => 2000]);
        app(OrderFinanceService::class)->recalculate($first->fresh());
        $this->assertSame(10000, $first->fresh()->commission_cents);
        app(OrderFinanceService::class)->markDelivered($second, '2026-12-03');
        $this->assertSame(21000, $second->fresh()->commission_cents);

        // Monthly schedule: payable on the 1st of next month; early payout is still allowed.
        $this->assertSame('2027-01-01', CommissionService::dueOn('2026-12-02', 'monthly'));
        $this->assertSame('2026-12-16', CommissionService::dueOn('2026-12-02', 'biweekly'));
        $this->assertSame('2027-01-01', CommissionService::dueOn('2026-12-20', 'biweekly'));
        $this->assertSame('2026-12-02', CommissionService::dueOn('2026-12-02', 'delivery'));
        $position = $commissions->position($employee->fresh());
        $this->assertSame(31000, $position['earned']);
        $this->assertSame(0, $position['due']);
        $this->assertSame(31000, $position['upcoming']);

        $this->post('/admin/employees/'.$employee->id.'/commission', ['amount' => '400', 'from_account_id' => $this->cash->id, 'occurred_on' => '2026-12-04', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('amount');
        $this->post('/admin/employees/'.$employee->id.'/commission', ['amount' => '250', 'from_account_id' => $this->cash->id, 'occurred_on' => '2026-12-04', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $position = $commissions->position($employee->fresh());
        $this->assertSame(25000, $position['paid']);
        $this->assertSame(6000, $position['unpaid']);
        $this->assertSame(500000 - 25000, app(BalanceService::class)->accountBalance($this->cash));

        // Profit counts the commission once, in the delivery month, and not the payout again.
        $month = app(ReportService::class)->monthly('2026-12')['summary'];
        $this->assertSame(31000, $month['عمولات الموظفين']);
        $this->assertSame(0, $month['المصروفات العامة']);
        $this->assertSame(106000 + 111000 - 31000, $month['مجمل الربح']);

        // The commissions category can't be used as a generic expense.
        $this->post('/admin/finance/record', ['type' => 'expense', 'amount' => '10', 'from_account_id' => $this->cash->id, 'ledger_category_id' => $commissions->categoryId(), 'occurred_on' => '2026-12-04', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('ledger_category_id');

        // The employee sees their commission; the owner sees it on the employees page.
        $this->actingAs($user)->get('/admin')->assertOk()->assertSee('عمولتي')->assertSee('اتصرفلك');
        $this->actingAs($this->owner)->get('/admin/employees')->assertOk()->assertSee('20% من قيمة الطلب')->assertSee('صرف عمولة');
        $this->get('/admin/orders/'.$first->id)->assertOk()->assertSee('عمولة الموظف')->assertSee($employee->name.' · 20% من قيمة الطلب');

        // The orders profit report shows who took each order and the commission per employee.
        $report = app(ReportService::class)->ordersProfit(['scope' => 'all']);
        $this->assertSame(31000, $report['sections']['عمولات الموظفين'][0]['العمولة']);
        $this->assertSame(2, $report['sections']['عمولات الموظفين'][0]['عدد الأوردرات']);
        $this->assertSame($employee->name, $report['sections']['ربح كل أوردر'][0]['الموظف']);
        $this->assertSame(106000 + 111000 - 31000, $report['summary']['ربح الأوردرات']);
        $this->get('/admin/reports/orders?scope=all')->assertOk()->assertSee('عمولات الموظفين');
        $this->assertSame([], app(LedgerVerifier::class)->errors());
    }

    public function test_reports_hub_and_the_everything_done_case(): void
    {
        $this->post('/admin/orders', $this->orderPayload(['paid' => '200', 'payment_account_id' => $this->cash->id]))->assertSessionHasNoErrors();
        $month = substr(CairoDate::today(), 0, 7);
        $report = app(ReportService::class)->forecast($month);
        $this->assertSame(1, $report['summary']['الطلبات المفتوحة']);
        $this->assertSame(86000, $report['summary']['باقي تحصيله']);
        $this->assertSame(106000, $report['summary']['ربح الأوردرات المفتوحة']);
        $this->assertSame(106000, $report['summary']['صافي الربح المتوقع']);

        // The case with my assumptions: Aramex will charge 45 to ship it, and 300 of other expenses are coming.
        $report = app(ReportService::class)->forecast($month, 4500, 30000);
        $this->assertSame(106000 - 4500, $report['summary']['ربح الأوردرات المفتوحة']);
        $this->assertSame(106000 - 4500 - 30000, $report['summary']['صافي الربح المتوقع']);
        // Money: 5000 cash + 200 deposit + 7777 InstaPay now, + 860 still to collect, − 45 shipping − 300 expenses.
        $this->assertSame(500000 + 20000 + 777700 + 86000 - 4500 - 30000, $report['summary']['الفلوس اللي هتبقى معاك']);
        $this->assertSame('success', $report['verdict']['tone']);

        // A month of salaries not paid yet turns it into a loss.
        Employee::create(['name' => 'موظف براتب', 'monthly_salary_cents' => 200000]);
        $report = app(ReportService::class)->forecast($month, 4500, 30000);
        $this->assertSame(106000 - 4500 - 30000 - 200000, $report['summary']['صافي الربح المتوقع']);
        $this->assertSame('danger', $report['verdict']['tone']);

        $this->get('/admin/reports')->assertOk()->assertSee('لو كل حاجة اتنفذت')->assertSee('الأرباح والخسائر');
        $this->get('/admin/reports/forecast?courier=45&expenses=300')->assertOk()->assertSee('هتكسب ولا هتخسر؟')->assertSee('هيبقى معاك كام فلوس؟')->assertSee('هتبقى خسران');
        $sidebar = $this->get('/admin')->assertOk();
        $sidebar->assertSee('كل التقارير')->assertDontSee('>التحويلات<', false);
    }
}
