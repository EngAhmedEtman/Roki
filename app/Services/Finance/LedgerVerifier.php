<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\LedgerTransaction;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockMovement;

class LedgerVerifier
{
    public function errors(): array
    {
        $errors = [];
        $b = app(BalanceService::class);
        foreach (Account::all() as $a) {
            if (! $a->allow_negative && $b->accountBalance($a) < 0) {
                $errors[] = 'رصيد سالب: '.$a->name;
            }
        }
        foreach (CustomerOrder::withTrashed()->get() as $o) {
            $paid = (int) $o->transactions()->effective()->whereIn('type', ['order_payment', 'courier_receivable'])->sum('amount_cents') - (int) $o->transactions()->effective()->where('type', 'deposit_refund')->sum('amount_cents');
            if ($paid !== $o->paid_cents) {
                $errors[] = 'المدفوع غير مطابق: '.$o->code;
            }
        }
        foreach (LedgerTransaction::where('type', 'reversal')->get() as $r) {
            $original = LedgerTransaction::find($r->reversal_of_id);
            if (! $original || ! $original->reversed_at || $original->amount_cents !== $r->amount_cents || $original->from_account_id !== $r->to_account_id || $original->to_account_id !== $r->from_account_id) {
                $errors[] = 'عكس غير مطابق: '.$r->id;
            }
        }
        foreach (LedgerTransaction::whereNotNull('reversed_at')->get() as $r) {
            if (! LedgerTransaction::where('reversal_of_id', $r->id)->exists()) {
                $errors[] = 'عكس مفقود: '.$r->id;
            }
        }
        foreach (LedgerTransaction::where('type', 'transfer')->get() as $r) {
            if (! $r->from_account_id || ! $r->to_account_id || $r->from_account_id === $r->to_account_id) {
                $errors[] = 'تحويل غير متوازن: '.$r->id;
            }
        }
        $stocked = Product::where('track_stock', true)->select('id');
        foreach (StockMovement::whereIn('product_id', $stocked)->selectRaw('product_id, stock_location_id, SUM(quantity) AS qty')->groupBy('product_id', 'stock_location_id')->having('qty', '<', 0)->get() as $r) {
            $errors[] = 'مخزون سالب: '.$r->product_id.' / '.$r->stock_location_id;
        }
        if (Partner::where('is_active', true)->exists() && (int) Partner::where('is_active', true)->sum('share_bp') !== 10000) {
            $errors[] = 'نسب الشراكة غير متوازنة.';
        }

        return $errors;
    }
}
