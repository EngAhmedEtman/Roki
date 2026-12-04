<?php

namespace App\Services\Orders;

use App\Models\Account;
use App\Models\CustomerOrder;
use App\Models\LedgerCategory;
use App\Models\LedgerTransaction;
use App\Models\Setting;
use App\Models\SupplierBill;
use App\Services\ActivityLogger;
use App\Services\Finance\LedgerService;
use App\Services\Finance\PeriodLockService;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OrderFinanceService
{
    public function __construct(private LedgerService $ledger, private PeriodLockService $periods) {}

    public function assertMutable(CustomerOrder $order): void
    {
        if ($order->delivered_on) {
            $this->periods->assertOpen($order->delivered_on->toDateString());
        }
    }

    public function recordPayment(CustomerOrder $order, int $amount, int $account, string $date, string $key): void
    {
        DB::transaction(function () use ($order, $amount, $account, $date, $key) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $this->assertMutable($order);
            $old = LedgerTransaction::where('idempotency_key', $key)->first();
            if ($old) {
                if ($old->customer_order_id !== $order->id) {
                    $this->fail('مفتاح مستخدم لطلب آخر.');
                }

                return;
            }
            if ($order->cancelled_at || $order->delivered_on) {
                $this->fail('تسجيل الدفعات متاح قبل التسليم فقط.');
            }
            if ($amount <= 0 || $amount > $order->balance_cents) {
                $this->fail('الدفعة تتجاوز الباقي على الطلب.');
            }
            $this->ledger->record('order_payment', ['customer_order_id' => $order->id, 'to_account_id' => $account, 'amount_cents' => $amount, 'occurred_on' => $date, 'idempotency_key' => $key]);
            $this->recalculate($order);
        });
    }

    public function recalculate(CustomerOrder $order): void
    {
        $rows = $order->transactions()->effective();
        $paid = (int) (clone $rows)->whereIn('type', ['order_payment', 'courier_receivable'])->sum('amount_cents') - (int) (clone $rows)->where('type', 'deposit_refund')->sum('amount_cents');
        $outstanding = (clone $rows)->where('type', 'courier_receivable')->exists() && ! $order->collected_at;
        $status = $outstanding ? 'with_courier' : ($paid >= $order->total_cents ? 'paid' : ($paid > 0 ? 'deposit' : 'unpaid'));
        $values = ['paid_cents' => $paid, 'payment_status' => $status];
        if ($order->delivered_on && ! $outstanding && $paid === $order->total_cents && ! $order->cancelled_at) {
            $values['status'] = 'completed';
            $values['collected_at'] = $order->collected_at ?? now();
        }
        $order->forceFill($values)->save();
        app(CommissionService::class)->sync($order);
    }

    public function markDelivered(CustomerOrder $order, string $date, ?int $account = null, ?string $key = null): void
    {
        DB::transaction(function () use ($order, $date, $account, $key) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            if ($order->delivered_on) {
                return;
            }
            if ($order->cancelled_at) {
                $this->fail('الطلب ملغي.');
            }
            $this->periods->assertOpen($date);
            if (Schema::hasTable('stock_movements')) {
                app(InventoryService::class)->deductForOrder($order, $date);
            }
            $remaining = $order->balance_cents;
            $courier = $order->delivery_method === 'aramex';
            if ($remaining > 0) {
                if ($courier) {
                    $account = $order->courier_account_id ?: (Setting::where('key', 'default_courier_account_id')->value('value') ?: Account::where('type', 'courier')->where('is_active', true)->value('id'));
                } elseif ($order->delivery_method === 'employee') {
                    $account = Account::where('type', 'custody')->where('employee_id', $order->delivery_employee_id)->value('id');
                }
                if (! $account) {
                    $this->fail('حدد حساب التحصيل.');
                }
                $this->ledger->record($courier ? 'courier_receivable' : 'order_payment', ['customer_order_id' => $order->id, 'amount_cents' => $remaining, 'to_account_id' => (int) $account, 'occurred_on' => $date, 'idempotency_key' => $key]);
            }
            $order->forceFill(['status' => 'delivered', 'delivered_on' => $date, 'courier_account_id' => $courier ? $account : null, 'collected_at' => $courier && $remaining > 0 ? null : now()])->save();
            $this->recalculate($order);
            ActivityLogger::log('order.delivered', $order);
        });
    }

    public function revertDelivery(CustomerOrder $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $this->assertMutable($order);
            if (DB::table('courier_settlement_orders')->where('customer_order_id', $order->id)->exists()) {
                $this->fail('اعكس التسوية أولًا.');
            }
            if ($order->delivery_method !== 'aramex') {
                $this->fail('عكس التسليم النقدي يحتاج رد التحصيل من شاشة الدفعات.');
            }
            foreach ($order->transactions()->effective()->where('type', 'courier_receivable')->get() as $r) {
                $this->ledger->reverse($r, $reason);
            }
            $order->update(['delivered_on' => null, 'collected_at' => null, 'status' => 'shipped']);
            $this->recalculate($order);
            ActivityLogger::log('order.delivery_reverted', $order, ['reason' => $reason]);
        });
    }

    public function cancel(CustomerOrder $order, string $disposition, ?int $account, string $date, string $key): void
    {
        DB::transaction(function () use ($order, $disposition, $account, $date, $key) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            if ($order->cancelled_at) {
                return;
            }
            $this->assertMutable($order);
            if ($order->delivered_on) {
                $this->fail('اعكس التسليم قبل الإلغاء.');
            }
            $this->periods->assertOpen($date);
            $paid = $order->paid_cents;
            if ($paid > 0) {
                if ($disposition === 'refund') {
                    $this->ledger->record('deposit_refund', ['from_account_id' => $account, 'customer_order_id' => $order->id, 'amount_cents' => $paid, 'occurred_on' => $date, 'idempotency_key' => $key]);
                } elseif ($disposition === 'forfeit') {
                    // Reclassify the deposit without creating new cash: reverse payment into the same account then recognise income there.
                    $rows = [];
                    foreach ($order->transactions()->effective()->where('type', 'order_payment')->get() as $r) {
                        $rows[] = ['type' => 'deposit_refund', 'from_account_id' => $r->to_account_id, 'customer_order_id' => $order->id, 'amount_cents' => $r->amount_cents, 'occurred_on' => $date];
                        $rows[] = ['type' => 'other_income', 'to_account_id' => $r->to_account_id, 'ledger_category_id' => LedgerCategory::where('key', 'forfeited_deposit')->value('id'), 'amount_cents' => $r->amount_cents, 'occurred_on' => $date, 'notes' => 'عربون غير مسترد '.$order->code];
                    }
                    $this->ledger->recordGroup($rows, $key);
                } else {
                    $this->fail('اختر رد العربون أو عدم استرداده.');
                }
            }
            if ($order->stock_deducted_at) {
                app(InventoryService::class)->returnOrder($order, $date);
            }
            if (Schema::hasTable('supplier_bills')) {
                SupplierBill::where('customer_order_id', $order->id)->delete();
            }
            $order->update(['cancelled_at' => now(), 'status' => 'cancelled']);
            $this->recalculate($order);
            ActivityLogger::log('order.cancelled', $order, ['deposit' => $disposition]);
        });
    }

    /**
     * What the courier charged us to ship this order (not what the customer paid for shipping).
     * Recorded once per order as a shipping expense linked to it; changing it reverses the old entry.
     */
    public function setCourierCost(CustomerOrder $order, int $cents, ?int $account, ?string $date = null, string $reason = 'تعديل شحن الطلب'): void
    {
        if ($cents < 0) {
            throw ValidationException::withMessages(['courier_cost' => 'تكلفة الشحن مش ممكن تبقى بالسالب.']);
        }
        $category = LedgerCategory::where('key', 'shipping')->value('id');
        $old = $order->transactions()->effective()->where('type', 'expense')->where('ledger_category_id', $category)->first();
        if ($old && $old->amount_cents === $cents && (int) $old->from_account_id === (int) $account) {
            return;
        }
        if ($cents > 0 && ! $account) {
            throw ValidationException::withMessages(['courier_cost_account_id' => 'حدد دفعت شحن أراميكس من أنهي حساب.']);
        }
        if ($old) {
            $this->ledger->reverse($old, $reason);
        }
        if ($cents > 0) {
            $this->ledger->record('expense', array_filter(['customer_order_id' => $order->id, 'ledger_category_id' => $category, 'from_account_id' => $account, 'amount_cents' => $cents, 'occurred_on' => $date, 'notes' => 'شحن أراميكس '.$order->code], fn ($v) => $v !== null));
        }
    }

    public function courierCost(CustomerOrder $order): ?LedgerTransaction
    {
        return $order->transactions()->effective()->where('type', 'expense')->whereHas('category', fn ($q) => $q->where('key', 'shipping'))->first();
    }

    public function profitability(CustomerOrder $order): array
    {
        // Before the order uses its products the product's current cost is shown as an estimate.
        $product = (int) \App\Models\CustomerOrderItem::query()->where('customer_order_items.customer_order_id', $order->id)->where('customer_order_items.kind', 'product')->leftJoin('products', 'products.id', '=', 'customer_order_items.product_id')->selectRaw('COALESCE(SUM(customer_order_items.quantity * COALESCE(customer_order_items.unit_cost_cents, products.cost_cents, 0)),0) AS cost')->value('cost');
        $supplies = (int) $order->supplies()->leftJoin('products', 'products.id', '=', 'order_supplies.product_id')->selectRaw('COALESCE(SUM(order_supplies.quantity * COALESCE(order_supplies.unit_cost_cents, products.cost_cents, 0)),0) AS cost')->value('cost');
        // Cards and stickers cost what their lines say, whether or not a print shop was picked for the bill.
        $print = (int) $order->print_cost_cents ?: (int) SupplierBill::where('customer_order_id', $order->id)->where('type', 'print')->sum('amount_cents');
        $direct = (int) $order->transactions()->effective()->whereIn('type', ['expense', 'partner_paid_expense'])->sum('amount_cents');

        $commission = (int) ($order->commission_cents ?? ($order->delivered_on ? 0 : (app(CommissionService::class)->calculate($order) ?? 0)));

        return ['revenue' => $order->total_cents, 'products' => $product, 'supplies' => $supplies, 'printing' => $print, 'direct' => $direct, 'commission' => $commission, 'profit' => $order->total_cents - $product - $supplies - $print - $direct - $commission];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['order' => $message]);
    }
}
