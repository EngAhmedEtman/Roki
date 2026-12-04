<?php

namespace App\Services\Orders;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Services\Finance\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LegacyOrderImporter
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (CustomerOrder::withTrashed()->orderBy('id')->get() as $order) {
                $customer = Customer::firstOrCreate(['phone' => Customer::normalizePhone($order->phone)], ['name' => $order->customer_name, 'address' => $order->address, 'alternate_phone' => $order->alternate_phone]);
                if (! $order->customer_id) {
                    $order->update(['customer_id' => $customer->id]);
                }
                if ($order->paid_cents > 0 && ! $order->transactions()->exists()) {
                    $account = Account::firstOrCreate(['identifier' => 'legacy-unspecified'], ['name' => 'رصيد قديم — غير محدد', 'type' => 'cash']);
                    app(LedgerService::class)->record('order_payment', ['customer_order_id' => $order->id, 'to_account_id' => $account->id, 'amount_cents' => $order->paid_cents, 'occurred_on' => $order->created_at->timezone('Africa/Cairo')->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'notes' => 'نقل المدفوع القديم']);
                }
                if ($order->status === 'completed' && ! $order->delivered_on) {
                    $date = $order->delivery_date?->toDateString() ?? $order->updated_at->timezone('Africa/Cairo')->toDateString();
                    $order->update(['status' => 'delivered', 'delivered_on' => $date]);
                    if ($order->balance_cents > 0) {
                        $courier = Account::where('type', 'courier')->firstOrFail();
                        app(LedgerService::class)->record('courier_receivable', ['customer_order_id' => $order->id, 'to_account_id' => $courier->id, 'amount_cents' => $order->balance_cents, 'occurred_on' => $date]);
                        $order->update(['courier_account_id' => $courier->id]);
                    } else {
                        $order->update(['collected_at' => now()]);
                    }
                }
                if ($order->status === 'cancelled' && ! $order->cancelled_at) {
                    $order->update(['cancelled_at' => $order->updated_at]);
                }
                app(OrderFinanceService::class)->recalculate($order);
            }
        });
    }
}
