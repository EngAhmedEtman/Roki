<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\Partner;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\Orders\OrderFinanceService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LedgerService
{
    // Required fields, then the only allowed accounting dimensions for each type.
    public const SHAPES = [
        'opening_balance' => [['to_account_id'], ['to_account_id']],
        'transfer' => [['from_account_id', 'to_account_id'], ['from_account_id', 'to_account_id']],
        'expense' => [['from_account_id', 'ledger_category_id'], ['from_account_id', 'ledger_category_id', 'customer_order_id', 'employee_id', 'platform', 'courier_settlement_id']],
        'partner_paid_expense' => [['partner_id', 'ledger_category_id'], ['partner_id', 'ledger_category_id', 'customer_order_id', 'platform']],
        'other_income' => [['to_account_id', 'ledger_category_id'], ['to_account_id', 'ledger_category_id', 'customer_order_id', 'courier_settlement_id']],
        'order_payment' => [['to_account_id', 'customer_order_id'], ['to_account_id', 'customer_order_id', 'employee_id']],
        'courier_receivable' => [['to_account_id', 'customer_order_id'], ['to_account_id', 'customer_order_id']],
        'courier_settlement' => [['from_account_id', 'to_account_id', 'courier_settlement_id'], ['from_account_id', 'to_account_id', 'courier_settlement_id']],
        'deposit_refund' => [['from_account_id', 'customer_order_id'], ['from_account_id', 'customer_order_id']],
        'partner_contribution' => [['partner_id'], ['partner_id', 'to_account_id']],
        'partner_withdrawal' => [['from_account_id', 'partner_id'], ['from_account_id', 'partner_id']],
        'partner_settlement' => [['partner_id', 'counter_partner_id'], ['partner_id', 'counter_partner_id']],
        'salary' => [['from_account_id', 'employee_id', 'period_month'], ['from_account_id', 'employee_id']],
        'employee_advance' => [['from_account_id', 'employee_id'], ['from_account_id', 'employee_id']],
        'advance_deduction' => [['employee_id', 'period_month'], ['employee_id']],
        'supplier_payment' => [['from_account_id', 'supplier_id'], ['from_account_id', 'supplier_id']],
        'custody_shortage' => [['from_account_id', 'custody_count_id'], ['from_account_id', 'custody_count_id', 'employee_id']],
        'custody_surplus' => [['to_account_id', 'custody_count_id'], ['to_account_id', 'custody_count_id', 'employee_id']],
    ];

    public function __construct(private BalanceService $balances, private PeriodLockService $periods) {}

    public function record(string $type, array $data): LedgerTransaction
    {
        return $this->recordGroup([['type' => $type] + $data], $data['idempotency_key'] ?? null)->first();
    }

    public function recordGroup(array $rows, ?string $key = null): Collection
    {
        return DB::transaction(function () use ($rows, $key) {
            if ($key) {
                if (! Str::isUuid($key)) {
                    $this->fail('مفتاح العملية غير صحيح.');
                }
                $old = LedgerTransaction::where('idempotency_key', $key)->first();
                if ($old) {
                    return LedgerTransaction::where('group_id', $old->group_id)->get();
                }
            }
            if (! $rows) {
                $this->fail('لا توجد حركات.');
            }
            $group = (string) Str::uuid();
            $created = collect();
            foreach ($rows as $i => $data) {
                $type = $data['type'] ?? '';
                if (! isset(self::SHAPES[$type])) {
                    $this->fail('نوع حركة غير مسموح.');
                }[$required,$allowed] = self::SHAPES[$type];
                foreach ($required as $field) {
                    if (empty($data[$field])) {
                        $this->fail('حقل مطلوب: '.$field);
                    }
                }
                $dimensions = ['from_account_id', 'to_account_id', 'ledger_category_id', 'customer_order_id', 'partner_id', 'counter_partner_id', 'employee_id', 'supplier_id', 'courier_settlement_id', 'custody_count_id', 'platform'];
                foreach (array_diff($dimensions, $allowed) as $field) {
                    if (! empty($data[$field])) {
                        $this->fail('حقل غير مسموح: '.$field);
                    }
                }
                if (! is_int($data['amount_cents'] ?? null) || $data['amount_cents'] <= 0 || $data['amount_cents'] > 9_000_000_000_000_000) {
                    $this->fail('مبلغ الحركة يجب أن يكون عددًا صحيحًا موجبًا بالقروش.');
                }
                $date = $data['occurred_on'] ?? CairoDate::today();
                $this->periods->assertOpen($date);
                $period = $data['period_month'] ?? CairoDate::monthOf($date);
                if (in_array($type, ['salary', 'advance_deduction'], true)) {
                    $requested = $period;
                    $period = $this->periods->firstOpen($period);
                    if ($requested !== $period) {
                        $data['notes'] = trim(($data['notes'] ?? '').' — مستحق عن شهر '.$requested);
                    }
                }
                $this->periods->assertMonthOpen($period);
                if (! empty($data['customer_order_id'])) {
                    app(OrderFinanceService::class)->assertMutable(CustomerOrder::withTrashed()->findOrFail($data['customer_order_id']));
                }
                if (($data['from_account_id'] ?? null) && ($data['from_account_id'] ?? null) == ($data['to_account_id'] ?? null)) {
                    $this->fail('الحساب المصدر والوجهة متطابقان.');
                }
                foreach (['from_account_id', 'to_account_id'] as $field) {
                    if (! empty($data[$field])) {
                        $a = Account::lockForUpdate()->findOrFail($data[$field]);
                        if (! $a->is_active) {
                            $this->fail('الحساب موقوف.');
                        }
                        if ($a->type === 'courier' && ! in_array($type, ['courier_receivable', 'courier_settlement', 'opening_balance'], true) && ! ($type === 'expense' && LedgerCategory::find($data['ledger_category_id'] ?? null)?->key === 'courier_fee' && ! empty($data['courier_settlement_id']))) {
                            $this->fail('حساب أراميكس يُستخدم من شاشة التسويات فقط.');
                        }
                        if ($type === 'courier_receivable' && ($field !== 'to_account_id' || $a->type !== 'courier')) {
                            $this->fail('يجب اختيار حساب شركة شحن.');
                        }
                        if (in_array($type, ['custody_shortage', 'custody_surplus'], true) && $a->type !== 'custody') {
                            $this->fail('يجب اختيار حساب عهدة.');
                        }
                    }
                }
                if ($type === 'courier_settlement' && (Account::find($data['from_account_id'])->type !== 'courier' || Account::find($data['to_account_id'])->type === 'courier')) {
                    $this->fail('حساب تسوية غير صحيح.');
                }
                if ($type === 'partner_settlement' && $data['partner_id'] == $data['counter_partner_id']) {
                    $this->fail('اختر شريكين مختلفين.');
                }
                foreach (['partner_id' => Partner::class, 'counter_partner_id' => Partner::class, 'employee_id' => Employee::class, 'supplier_id' => Supplier::class] as $field => $model) {
                    if (! empty($data[$field]) && ! $model::findOrFail($data[$field])->is_active) {
                        $this->fail('الطرف المحدد موقوف.');
                    }
                }
                if ($type === 'advance_deduction' && $data['amount_cents'] > $this->balances->employeePosition((int) $data['employee_id'])) {
                    $this->fail('خصم السلفة يتجاوز الرصيد المستحق.');
                }
                if ($type === 'partner_contribution' && empty($data['to_account_id']) && empty($data['is_opening'])) {
                    $this->fail('المساهمة بدون حساب مسموحة للأرصدة الافتتاحية فقط.');
                }
                if (! empty($data['ledger_category_id'])) {
                    $cat = LedgerCategory::findOrFail($data['ledger_category_id']);
                    $kind = $type === 'other_income' ? 'income' : 'expense';
                    if (! $cat->is_active || $cat->kind !== $kind) {
                        $this->fail('التصنيف غير صحيح.');
                    }
                    if ($cat->key === 'ads' && empty($data['platform'])) {
                        $this->fail('حدد منصة الإعلان.');
                    }
                }
                $values = collect($data)->only(array_merge($dimensions, ['amount_cents', 'notes', 'receipt_path', 'is_opening']))->all();
                $created->push(LedgerTransaction::create($values + ['type' => $type, 'group_id' => $group, 'idempotency_key' => $i === 0 ? $key : null, 'occurred_on' => $date, 'period_month' => $period, 'created_by' => auth()->id()]));
            }
            $this->assertBalances($created);
            ActivityLogger::log('ledger.recorded', $created->first(), ['group_id' => $group, 'ids' => $created->pluck('id')->all()]);

            return $created;
        });
    }

    private function assertBalances($rows): void
    {
        foreach ($rows->flatMap(fn ($r) => [$r->from_account_id, $r->to_account_id])->filter()->unique()->sort() as $id) {
            $a = Account::findOrFail($id);
            $balance = $this->balances->accountBalance($a);
            if (! $a->allow_negative && $balance < 0) {
                $this->fail('الرصيد المتاح في «'.$a->name.'»: '.Money::number($balance + $rows->where('from_account_id', $id)->sum('amount_cents') - $rows->where('to_account_id', $id)->sum('amount_cents'), true).' ج.م.');
            }
        }
    }

    public function reverse(LedgerTransaction|string $transaction, string $reason, ?string $date = null): Collection
    {
        if (! trim($reason)) {
            $this->fail('سبب العكس مطلوب.');
        }

        return DB::transaction(function () use ($transaction, $reason, $date) {
            $group = $transaction instanceof LedgerTransaction ? $transaction->group_id : $transaction;
            $rows = LedgerTransaction::where('group_id', $group)->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->contains(fn ($r) => $r->reversal_of_id || $r->reversed_at)) {
                $this->fail('المجموعة غير موجودة أو معكوسة بالفعل.');
            }
            $date ??= CairoDate::today();
            $this->periods->assertOpen($date);
            $reverseGroup = (string) Str::uuid();
            $created = collect();
            foreach ($rows as $r) {
                $this->periods->assertOpen($r->occurred_on->toDateString());
                $this->periods->assertMonthOpen($r->period_month);
                $values = $r->only(['amount_cents', 'ledger_category_id', 'customer_order_id', 'partner_id', 'counter_partner_id', 'employee_id', 'supplier_id', 'courier_settlement_id', 'custody_count_id', 'platform']);
                $created->push(LedgerTransaction::create($values + ['type' => 'reversal', 'group_id' => $reverseGroup, 'occurred_on' => $date, 'period_month' => CairoDate::monthOf($date), 'from_account_id' => $r->to_account_id, 'to_account_id' => $r->from_account_id, 'reversal_of_id' => $r->id, 'notes' => $reason, 'created_by' => auth()->id()]));
                $r->update(['reversed_at' => now()]);
            }
            $this->assertBalances($created);
            foreach ($rows->pluck('employee_id')->filter()->unique() as $employee) {
                if ($this->balances->employeePosition((int) $employee) < 0) {
                    $this->fail('لا يمكن عكس سلفة سبق خصمها من الراتب.');
                }
            }
            ActivityLogger::log('ledger.reversed', $rows->first(), ['reason' => $reason, 'reversal_group' => $reverseGroup]);

            return $created;
        });
    }

    public function replace(LedgerTransaction|string $group, array $rows, string $reason, ?string $key = null): Collection
    {
        return DB::transaction(function () use ($group, $rows, $reason, $key) {
            $this->reverse($group, $reason);

            return $this->recordGroup($rows, $key);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['amount' => $message]);
    }
}
