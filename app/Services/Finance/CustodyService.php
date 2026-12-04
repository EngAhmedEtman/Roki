<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\CustodyCount;
use App\Models\CustodyRemittance;
use App\Models\Product;
use App\Models\StockLocation;
use App\Services\ActivityLogger;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustodyService
{
    public function countCash(Account $account, int $counted, string $date, string $key, ?string $notes = null): CustodyCount
    {
        return DB::transaction(function () use ($account, $counted, $date, $key, $notes) {
            if ($old = CustodyCount::where('idempotency_key', $key)->first()) {
                return $old;
            }
            if ($account->type !== 'custody' || $counted < 0) {
                $this->fail('اختر عهدة ومبلغًا صحيحًا.');
            }
            $expected = app(BalanceService::class)->accountBalance($account);

            return CustodyCount::create(['kind' => 'cash', 'account_id' => $account->id, 'expected' => ['cents' => $expected], 'counted' => ['cents' => $counted], 'difference_cents' => $counted - $expected, 'occurred_on' => $date, 'counted_by' => auth()->id(), 'idempotency_key' => $key, 'notes' => $notes]);
        });
    }

    public function countStock(StockLocation $location, array $counts, string $date, string $key, ?string $notes = null): CustodyCount
    {
        return DB::transaction(function () use ($location, $counts, $date, $key, $notes) {
            if ($old = CustodyCount::where('idempotency_key', $key)->first()) {
                return $old;
            }
            if ($location->type !== 'custody' || ! $counts) {
                $this->fail('اختر عهدة وبنود الجرد.');
            }
            $expected = [];
            foreach ($counts as $id => $qty) {
                $p = Product::findOrFail($id);
                if (! is_int($qty) || $qty < 0) {
                    $this->fail('الكمية الفعلية عدد صحيح غير سالب.');
                }
                $expected[$id] = app(InventoryService::class)->quantity($p, $location->id);
            }

            return CustodyCount::create(['kind' => 'stock', 'stock_location_id' => $location->id, 'expected' => $expected, 'counted' => $counts, 'occurred_on' => $date, 'counted_by' => auth()->id(), 'idempotency_key' => $key, 'notes' => $notes]);
        });
    }

    public function approve(CustodyCount $count, bool $asAdvance = false, bool $reject = false, string $reason = ''): void
    {
        DB::transaction(function () use ($count, $asAdvance, $reject, $reason) {
            $count = CustodyCount::lockForUpdate()->findOrFail($count->id);
            if ($count->status !== 'pending') {
                $this->fail('هذا الجرد تمت مراجعته بالفعل.');
            }app(PeriodLockService::class)->assertOpen($count->occurred_on->toDateString());
            $group = null;
            if (! $reject) {
                if ($count->kind === 'cash') {
                    $a = Account::findOrFail($count->account_id);
                    if (app(BalanceService::class)->accountBalance($a) !== $count->expected['cents']) {
                        $this->fail('رصيد العهدة تغير بعد الجرد. سجل جردًا جديدًا.');
                    }
                    $diff = $count->difference_cents;
                    if ($diff) {
                        $type = $diff > 0 ? 'custody_surplus' : ($asAdvance ? 'employee_advance' : 'custody_shortage');
                        $row = ['amount_cents' => abs($diff), 'employee_id' => $a->employee_id, 'occurred_on' => $count->occurred_on->toDateString(), 'notes' => $reason];
                        $row[$diff > 0 ? 'to_account_id' : 'from_account_id'] = $a->id;
                        if (! $asAdvance || $diff > 0) {
                            $row['custody_count_id'] = $count->id;
                        }
                        $group = app(LedgerService::class)->record($type, $row)->group_id;
                    }
                } else {
                    $s = app(InventoryService::class);
                    foreach ($count->expected as $id => $qty) {
                        if ($s->quantity((int) $id, $count->stock_location_id) !== $qty) {
                            $this->fail('حركة المخزون تغيرت بعد الجرد. سجل جردًا جديدًا.');
                        }
                    }
                    $s->adjust($count->stock_location_id, $count->counted, $count->occurred_on->toDateString(), $reason ?: 'اعتماد جرد عهدة '.$count->id);
                }
            }
            $count->update(['status' => $reject ? 'rejected' : 'approved', 'approved_by' => auth()->id(), 'approved_at' => now(), 'group_id' => $group]);
            ActivityLogger::log('custody.reviewed', $count, ['reason' => $reason, 'as_advance' => $asAdvance]);
        });
    }

    public function remit(Account $from, Account $to, int $amount, string $date, string $key): CustodyRemittance
    {
        return DB::transaction(function () use ($from, $to, $amount, $date, $key) {
            if ($old = CustodyRemittance::where('idempotency_key', $key)->first()) {
                return $old;
            }
            if ($from->type !== 'custody' || $to->type === 'courier' || $from->id === $to->id || ! $from->is_active || ! $to->is_active || $amount <= 0 || app(BalanceService::class)->accountBalance($from) < $amount) {
                $this->fail('راجع مبلغ وحساب تسليم العهدة.');
            }app(PeriodLockService::class)->assertOpen($date);

            return CustodyRemittance::create(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount_cents' => $amount, 'occurred_on' => $date, 'idempotency_key' => $key, 'created_by' => auth()->id()]);
        });
    }

    public function receive(CustodyRemittance $remittance, bool $reject = false): void
    {
        DB::transaction(function () use ($remittance, $reject) {
            $r = CustodyRemittance::lockForUpdate()->findOrFail($remittance->id);
            if ($r->status !== 'pending') {
                $this->fail('التحويل تمت مراجعته بالفعل.');
            }
            $group = null;
            if (! $reject) {
                $group = app(LedgerService::class)->record('transfer', ['from_account_id' => $r->from_account_id, 'to_account_id' => $r->to_account_id, 'amount_cents' => $r->amount_cents, 'occurred_on' => $r->occurred_on->toDateString(), 'idempotency_key' => $r->idempotency_key])->group_id;
            }
            $r->update(['status' => $reject ? 'rejected' : 'approved', 'approved_at' => now(), 'approved_by' => auth()->id(), 'group_id' => $group]);
            ActivityLogger::log('custody.remittance_reviewed', $r);
        });
    }

    private function fail(string $m): never
    {
        throw ValidationException::withMessages(['custody' => $m]);
    }
}
