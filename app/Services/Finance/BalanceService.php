<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Employee;
use App\Models\LedgerTransaction;
use App\Models\Partner;
use App\Support\Money;

class BalanceService
{
    public function accountBalance(Account|int $account, ?string $date = null): int
    {
        $id = $account instanceof Account ? $account->id : $account;

        return (int) LedgerTransaction::when($date, fn ($q) => $q->whereDate('occurred_on', '<=', $date))->where(fn ($q) => $q->where('from_account_id', $id)->orWhere('to_account_id', $id))->selectRaw('COALESCE(SUM(CASE WHEN to_account_id = ? THEN amount_cents ELSE 0 END),0) - COALESCE(SUM(CASE WHEN from_account_id = ? THEN amount_cents ELSE 0 END),0) AS balance', [$id, $id])->value('balance');
    }

    public function allBalances(?string $date = null): array
    {
        $base = LedgerTransaction::when($date, fn ($q) => $q->whereDate('occurred_on', '<=', $date));
        $in = (clone $base)->whereNotNull('to_account_id')->selectRaw('to_account_id, SUM(amount_cents) AS total')->groupBy('to_account_id')->pluck('total', 'to_account_id');
        $out = (clone $base)->whereNotNull('from_account_id')->selectRaw('from_account_id, SUM(amount_cents) AS total')->groupBy('from_account_id')->pluck('total', 'from_account_id');

        return Account::orderBy('sort_order')->get()->mapWithKeys(fn ($a) => [$a->id => (int) ($in[$a->id] ?? 0) - (int) ($out[$a->id] ?? 0)])->all();
    }

    public function partnerPosition(Partner|int $partner, ?array $range = null): array
    {
        $id = $partner instanceof Partner ? $partner->id : $partner;
        $rows = LedgerTransaction::effective()->where(fn ($q) => $q->where('partner_id', $id)->orWhere('counter_partner_id', $id))->when($range, fn ($q) => $q->whereDateBetween('occurred_on', $range))->get();
        $result = ['contributions' => 0, 'expenses' => 0, 'withdrawals' => 0, 'settlements_paid' => 0, 'settlements_received' => 0];
        foreach ($rows as $r) {
            $key = match ($r->type) {
                'partner_contribution' => 'contributions','partner_paid_expense' => 'expenses','partner_withdrawal' => 'withdrawals','partner_settlement' => $r->partner_id === $id ? 'settlements_paid' : 'settlements_received',default => null
            };
            if ($key) {
                $result[$key] += $r->amount_cents;
            }
        }
        $result['net'] = $result['contributions'] + $result['expenses'] + $result['settlements_paid'] - $result['withdrawals'] - $result['settlements_received'];

        return $result;
    }

    public function settlement(): ?array
    {
        $p = Partner::where('is_active', true)->get();
        if ($p->count() !== 2 || $p->sum('share_bp') !== 10000) {
            return null;
        } $a = $this->partnerPosition($p[0])['net'];
        $b = $this->partnerPosition($p[1])['net'];
        $payer = $a < $b ? $p[0] : $p[1];
        $receiver = $a < $b ? $p[1] : $p[0];

        return ['payer' => $payer, 'receiver' => $receiver, 'amount_cents' => Money::divide(abs($a - $b) * $payer->share_bp, 10000)];
    }

    public function employeePosition(Employee|int $employee): int
    {
        $id = $employee instanceof Employee ? $employee->id : $employee;

        return (int) LedgerTransaction::effective()->where('employee_id', $id)->selectRaw("COALESCE(SUM(CASE WHEN type = 'employee_advance' THEN amount_cents WHEN type = 'advance_deduction' THEN -amount_cents ELSE 0 END),0) AS balance")->value('balance');
    }
}
