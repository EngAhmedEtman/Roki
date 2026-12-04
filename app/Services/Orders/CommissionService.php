<?php

namespace App\Services\Orders;

use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Services\ActivityLogger;
use App\Services\Finance\LedgerService;
use App\Support\CairoDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sales commission for the employee who took an order.
 *
 * - Earned only when the order is delivered (and not cancelled). The amount is fixed on the order at
 *   delivery so later rate changes never rewrite past orders; it is recalculated only when the order
 *   itself is edited after delivery.
 * - Percent commission is taken from the order value after discount, without customer shipping.
 * - It becomes payable by the employee's schedule; the owner may still pay any earned amount early.
 * - Payouts are expenses in the "commissions" category linked to the employee. The monthly profit
 *   counts commission in the month the order was delivered, so the payout itself is not counted twice.
 */
class CommissionService
{
    public const CATEGORY = 'commissions';

    public function sync(CustomerOrder $order, bool $refresh = false): void
    {
        $earned = $order->delivered_on && ! $order->cancelled_at && $order->sales_employee_id;
        $value = $earned ? ($refresh || $order->commission_cents === null ? $this->calculate($order) : $order->commission_cents) : null;
        if ($value !== $order->commission_cents) {
            $order->forceFill(['commission_cents' => $value])->save();
        }
    }

    public function calculate(CustomerOrder $order): ?int
    {
        $employee = $order->sales_employee_id ? Employee::find($order->sales_employee_id) : null;
        if (! $employee) {
            return null;
        }

        return match ($employee->commission_type) {
            'fixed' => (int) $employee->commission_value,
            'percent' => Money::divide(max(0, $order->subtotal_cents - $order->discount_cents) * (int) $employee->commission_value, 10000),
            default => 0,
        };
    }

    /** The day an order's commission becomes payable under a schedule. */
    public static function dueOn(string $deliveredOn, string $schedule): string
    {
        $day = CarbonImmutable::parse($deliveredOn);

        return match ($schedule) {
            'delivery' => $day->toDateString(),
            'biweekly' => $day->day <= 15 ? $day->setDay(16)->toDateString() : $day->addMonthNoOverflow()->startOfMonth()->toDateString(),
            default => $day->addMonthNoOverflow()->startOfMonth()->toDateString(),
        };
    }

    /** Orders that earned a commission for the employee, newest first, each with its due date. */
    public function orders(Employee $employee, ?int $limit = null): Collection
    {
        return CustomerOrder::withTrashed()->where('sales_employee_id', $employee->id)->whereNotNull('delivered_on')->whereNull('cancelled_at')->where('commission_cents', '>', 0)
            ->latest('delivered_on')->latest('id')->when($limit, fn ($q) => $q->limit($limit))->get()
            ->each(fn ($o) => $o->setAttribute('commission_due_on', self::dueOn($o->delivered_on->toDateString(), $employee->commission_schedule)));
    }

    /**
     * @return array{earned: int, paid: int, unpaid: int, due: int, upcoming: int, next_due_on: ?string, pending: int, this_month: int}
     */
    public function position(Employee $employee): array
    {
        $today = CairoDate::today();
        $orders = $this->orders($employee);
        $earned = (int) $orders->sum('commission_cents');
        $payable = (int) $orders->filter(fn ($o) => $o->commission_due_on <= $today)->sum('commission_cents');
        $paid = $this->paid($employee);
        $unpaid = $earned - $paid;
        $due = max(0, min($unpaid, $payable - $paid));
        $month = substr($today, 0, 7);

        return [
            'earned' => $earned,
            'paid' => $paid,
            'unpaid' => $unpaid,
            'due' => $due,
            'upcoming' => max(0, $unpaid - $due),
            'next_due_on' => $orders->filter(fn ($o) => $o->commission_due_on > $today)->min('commission_due_on'),
            // Orders taken but not delivered yet: shown to the employee as "on the way".
            'pending' => CustomerOrder::where('sales_employee_id', $employee->id)->whereNull('delivered_on')->whereNull('cancelled_at')->count(),
            'this_month' => (int) $orders->filter(fn ($o) => $o->delivered_on->format('Y-m') === $month)->sum('commission_cents'),
        ];
    }

    public function paid(Employee $employee): int
    {
        return (int) LedgerTransaction::effective()->where('type', 'expense')->where('employee_id', $employee->id)
            ->where('ledger_category_id', $this->categoryId())->sum('amount_cents');
    }

    public function pay(Employee $employee, int $amount, int $account, string $date, string $key, ?string $notes = null): LedgerTransaction
    {
        $unpaid = $this->position($employee)['unpaid'];
        if ($amount < 1 || $amount > $unpaid) {
            throw ValidationException::withMessages(['amount' => 'المبلغ لازم يكون بين 1 و'.Money::number($unpaid).' ج.م (العمولة اللي لسه ماتصرفتش).']);
        }
        $row = app(LedgerService::class)->record('expense', ['from_account_id' => $account, 'employee_id' => $employee->id, 'ledger_category_id' => $this->categoryId(), 'amount_cents' => $amount, 'occurred_on' => $date, 'notes' => $notes ?: 'عمولة '.$employee->name, 'idempotency_key' => $key]);
        ActivityLogger::log('commission.paid', $employee, ['amount_cents' => $amount, 'transaction_id' => $row->id]);

        return $row;
    }

    public function categoryId(): ?int
    {
        return LedgerCategory::where('key', self::CATEGORY)->value('id');
    }
}
