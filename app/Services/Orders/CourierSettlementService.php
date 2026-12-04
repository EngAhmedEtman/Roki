<?php

namespace App\Services\Orders;

use App\Models\Account;
use App\Models\CourierSettlement;
use App\Models\CustomerOrder;
use App\Models\LedgerCategory;
use App\Services\ActivityLogger;
use App\Services\Finance\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourierSettlementService
{
    public function settle(array $ids, int $received, int $to, string $date, string $key, bool $confirmSurplus = false): CourierSettlement
    {
        return DB::transaction(function () use ($ids, $received, $to, $date, $key, $confirmSurplus) {
            if ($old = CourierSettlement::where('idempotency_key', $key)->first()) {
                return $old;
            }
            $orders = CustomerOrder::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if (! $ids || $orders->count() !== count(array_unique($ids)) || $orders->contains(fn ($o) => $o->payment_status !== 'with_courier' || ! $o->delivered_on || $o->collected_at) || $orders->pluck('courier_account_id')->unique()->count() !== 1) {
                $this->fail('اختر طلبات مستحقة من نفس شركة الشحن.');
            }
            if (DB::table('courier_settlement_orders')->whereIn('customer_order_id', $ids)->exists()) {
                $this->fail('طلب دخل تسوية بالفعل.');
            }
            if (Account::findOrFail($to)->type === 'courier') {
                $this->fail('اختر حساب استلام.');
            }
            $amounts = [];
            foreach ($orders as $o) {
                app(OrderFinanceService::class)->assertMutable($o);
                $amounts[$o->id] = (int) $o->transactions()->effective()->where('type', 'courier_receivable')->sum('amount_cents');
            }
            $expected = array_sum($amounts);
            if ($received < 0 || $expected <= 0 || ($received > $expected && ! $confirmSurplus)) {
                $this->fail('الزيادة تحتاج تأكيدًا صريحًا.');
            }
            $fee = max(0, $expected - $received);
            $surplus = max(0, $received - $expected);
            $settlement = CourierSettlement::create(['courier_account_id' => $orders->first()->courier_account_id, 'to_account_id' => $to, 'occurred_on' => $date, 'expected_cents' => $expected, 'received_cents' => $received, 'fee_cents' => $fee, 'surplus_cents' => $surplus, 'idempotency_key' => $key, 'created_by' => auth()->id()]);
            $base = ['occurred_on' => $date, 'courier_settlement_id' => $settlement->id];
            $rows = [];
            $transferred = min($expected, $received);
            if ($transferred) {
                $rows[] = ['type' => 'courier_settlement', 'from_account_id' => $settlement->courier_account_id, 'to_account_id' => $to, 'courier_settlement_id' => $settlement->id, 'amount_cents' => $transferred] + $base;
            }
            if ($fee) {
                $rows[] = ['type' => 'expense', 'from_account_id' => $settlement->courier_account_id, 'ledger_category_id' => LedgerCategory::where('key', 'courier_fee')->value('id'), 'amount_cents' => $fee] + $base;
            }
            if ($surplus) {
                $rows[] = ['type' => 'other_income', 'to_account_id' => $to, 'ledger_category_id' => LedgerCategory::where('key', 'courier_surplus')->value('id'), 'amount_cents' => $surplus] + $base;
            }
            $rows = app(LedgerService::class)->recordGroup($rows, $key);
            $settlement->update(['group_id' => $rows->first()->group_id]);
            foreach ($orders as $o) {
                $settlement->orders()->attach($o->id, ['amount_cents' => $amounts[$o->id]]);
                $o->update(['collected_at' => now()]);
                app(OrderFinanceService::class)->recalculate($o);
            }

            return $settlement;
        });
    }

    public function reverse(CourierSettlement $s, string $reason): void
    {
        DB::transaction(function () use ($s, $reason) {
            $s = CourierSettlement::lockForUpdate()->findOrFail($s->id);
            if ($s->reversed_at) {
                $this->fail('التسوية معكوسة بالفعل.');
            }
            foreach ($s->orders as $o) {
                app(OrderFinanceService::class)->assertMutable($o);
            }app(LedgerService::class)->reverse($s->group_id, $reason);
            foreach ($s->orders as $o) {
                $o->update(['collected_at' => null, 'status' => 'delivered']);
                app(OrderFinanceService::class)->recalculate($o);
            }
            ActivityLogger::log('courier.reversed', $s, ['orders' => $s->orders->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'amount_cents' => $o->pivot->amount_cents])->all(), 'reason' => $reason]);
            $s->orders()->detach();
            $s->update(['reversed_at' => now()]);
        });
    }

    private function fail(string $m): never
    {
        throw ValidationException::withMessages(['settlement' => $m]);
    }
}
