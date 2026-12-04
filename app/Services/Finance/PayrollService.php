<?php

namespace App\Services\Finance;

use App\Models\Employee;
use App\Models\LedgerTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function pay(Employee $employee, int $cash, int $deduction, int $account, string $month, string $date, string $key)
    {
        return DB::transaction(function () use ($employee, $cash, $deduction, $account, $month, $date, $key) {
            if ($old = LedgerTransaction::where('idempotency_key', $key)->first()) {
                return LedgerTransaction::where('group_id', $old->group_id)->get();
            }
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            if (! $employee->is_active || $cash < 0 || $deduction < 0 || $cash + $deduction <= 0 || $deduction > app(BalanceService::class)->employeePosition($employee)) {
                throw ValidationException::withMessages(['amount' => 'راجع المبلغ ورصيد السلف.']);
            }
            $rows = [];
            $base = ['employee_id' => $employee->id, 'period_month' => $month, 'occurred_on' => $date];
            if ($cash) {
                $rows[] = ['type' => 'salary', 'amount_cents' => $cash, 'from_account_id' => $account] + $base;
            }
            if ($deduction) {
                $rows[] = ['type' => 'advance_deduction', 'amount_cents' => $deduction] + $base;
            }

            return app(LedgerService::class)->recordGroup($rows, $key);
        });
    }
}
