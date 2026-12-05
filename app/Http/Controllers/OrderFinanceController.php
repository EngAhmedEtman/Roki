<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CourierSettlement;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\LedgerTransaction;
use App\Services\CustomerOrderService;
use App\Services\Finance\LedgerService;
use App\Services\Inventory\InventoryService;
use App\Services\Orders\CourierSettlementService;
use App\Services\Orders\OrderFinanceService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderFinanceController extends Controller
{
    private function accountScope(Request $r, int $id): void
    {
        abort_unless($r->user()->canReceiveInto(Account::findOrFail($id)), 403);
    }

    public function payment(Request $r, CustomerOrder $order, OrderFinanceService $s)
    {
        $d = $r->validate(['amount' => 'required|string', 'account_id' => 'required|exists:accounts,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid']);
        $this->accountScope($r, (int) $d['account_id']);
        $s->recordPayment($order, Money::parse($d['amount']), (int) $d['account_id'], $d['occurred_on'], $d['idempotency_key']);

        return back()->with('success', 'تم تسجيل الدفعة.');
    }

    public function status(Request $r, CustomerOrder $order, OrderFinanceService $s)
    {
        $d = $r->validate(['status' => 'required|in:ready,shipped,delivered,cancelled,revert', 'occurred_on' => 'required|date_format:Y-m-d', 'account_id' => 'nullable|exists:accounts,id', 'deposit' => 'nullable|in:refund,forfeit', 'reason' => 'nullable|string|max:3000', 'idempotency_key' => 'required|uuid', 'courier_cost' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'], 'courier_cost_account_id' => 'nullable|exists:accounts,id']);
        DB::transaction(function () use ($r, $order, $s, $d) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $s->assertMutable($order);
            // Shipping or delivering with Aramex is when the owner knows what Aramex charged for this order.
            if (in_array($d['status'], ['shipped', 'delivered'], true) && ($d['courier_cost'] ?? '') !== '' && $r->user()->can('orders.edit_costs')) {
                $cents = Money::parse($d['courier_cost']);
                $account = isset($d['courier_cost_account_id']) ? (int) $d['courier_cost_account_id'] : null;
                if ($cents && ! $account) {
                    throw ValidationException::withMessages(['courier_cost_account_id' => 'حدد دفعت شحن أراميكس من أنهي حساب.']);
                }
                $order->forceFill(['courier_cost_cents' => $cents ?: null, 'courier_cost_account_id' => $cents ? $account : null])->save();
            }
            if (! empty($d['account_id'])) {
                $this->accountScope($r, (int) $d['account_id']);
            }match ($d['status']) {
                'delivered' => $s->markDelivered($order, $d['occurred_on'], isset($d['account_id']) ? (int) $d['account_id'] : null, $d['idempotency_key']),'cancelled' => $s->cancel($order, $d['deposit'] ?? '', isset($d['account_id']) ? (int) $d['account_id'] : null, $d['occurred_on'], $d['idempotency_key']),'revert' => $this->revert($s, $order, $d['reason'] ?? ''),default => $this->prepare($order, $d['status'], $d['occurred_on'])
            };
            $order->refresh()->increment('version');
            app(CustomerOrderService::class)->revision($order->refresh(), $r->user()->id, 'تغيير الحالة');
        });

        return back()->with('success', 'تم تحديث الحالة والآثار المرتبطة بها.');
    }

    /** The owner types what each line cost and what the courier took; allowed at any time, even after delivery. */
    public function costs(Request $r, CustomerOrder $order, OrderFinanceService $s)
    {
        $money = ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'];
        $r->merge(['items' => array_map(fn ($v) => $v === null || trim((string) $v) === '' ? null : Money::normalize((string) $v), (array) $r->input('items', [])), 'supplies' => array_map(fn ($v) => $v === null || trim((string) $v) === '' ? null : Money::normalize((string) $v), (array) $r->input('supplies', []))]);
        $d = $r->validate(['items' => 'nullable|array', 'items.*' => $money, 'supplies' => 'nullable|array', 'supplies.*' => $money, 'courier_cost' => $money, 'courier_cost_account_id' => 'nullable|exists:accounts,id']);
        DB::transaction(function () use ($r, $order, $s, $d) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $s->assertMutable($order);
            foreach ($d['items'] ?? [] as $id => $cost) {
                $order->items()->whereKey((int) $id)->firstOrFail()->update(['unit_cost_cents' => $cost === null ? null : Money::parse($cost)]);
            }
            foreach ($d['supplies'] ?? [] as $id => $cost) {
                $order->supplies()->whereKey((int) $id)->firstOrFail()->update(['unit_cost_cents' => $cost === null ? null : Money::parse($cost)]);
            }
            $order->forceFill(['print_cost_cents' => (int) $order->items()->whereIn('kind', \App\Models\CustomerOrderItem::PRINT_KINDS)->selectRaw('COALESCE(SUM(quantity * unit_cost_cents), 0) AS cost')->value('cost')])->save();
            app(\App\Services\Inventory\PurchaseService::class)->printBill($order);
            if ($order->stock_deducted_at && ! $order->cancelled_at) {
                app(InventoryService::class)->deductForOrder($order);
            }
            if ($r->has('courier_cost')) {
                $s->planCourierCost($order, ($d['courier_cost'] ?? null) === null ? null : Money::parse($d['courier_cost']), isset($d['courier_cost_account_id']) ? (int) $d['courier_cost_account_id'] : null, CairoDate::today());
            }
            $order->refresh()->increment('version');
            \App\Services\ActivityLogger::log('order.costs_updated', $order);
            app(CustomerOrderService::class)->revision($order->refresh(), $r->user()->id, 'تعديل التكاليف');
        });

        return back()->with('success', 'تم حفظ تكاليف الأوردر.');
    }

    private function prepare(CustomerOrder $order, string $status, string $date): void
    {
        if ($order->delivered_on || $order->cancelled_at) {
            throw ValidationException::withMessages(['status' => 'الطلب متسلم أو ملغي — اعكس التسليم الأول.']);
        }
        app(InventoryService::class)->deductForOrder($order, $date);
        $order->update(['status' => $status]);
        // Shipping is when the planned courier cost is actually paid.
        app(OrderFinanceService::class)->syncCourierCost($order->refresh(), $date);
    }

    private function revert(OrderFinanceService $s, CustomerOrder $order, string $reason): void
    {
        Gate::authorize('orders.revert_delivery');
        $s->revertDelivery($order, $reason);
    }

    public function reversePayment(Request $r, CustomerOrder $order, LedgerTransaction $transaction, OrderFinanceService $s)
    {
        $d = $r->validate(['reason' => 'required|string|max:3000', 'account_id' => 'nullable|exists:accounts,id', 'idempotency_key' => 'required|uuid']);
        abort_unless($transaction->customer_order_id === $order->id && $transaction->type === 'order_payment', 404);
        if ($order->delivered_on || $order->cancelled_at) {
            throw ValidationException::withMessages(['reason' => 'الطلب متسلم أو ملغي — اعكس التسليم الأول.']);
        }
        DB::transaction(function () use ($r, $d, $order, $transaction, $s) {
            $s->assertMutable($order);
            app(LedgerService::class)->reverse($transaction, $d['reason']);
            if (! empty($d['account_id'])) {
                $this->accountScope($r, (int) $d['account_id']);
                app(LedgerService::class)->record('order_payment', ['customer_order_id' => $order->id, 'amount_cents' => $transaction->amount_cents, 'to_account_id' => (int) $d['account_id'], 'idempotency_key' => $d['idempotency_key']]);
            }
            $s->recalculate($order);
        });

        return back()->with('success', 'تم تصحيح الدفعة.');
    }

    public function courier()
    {
        return view('admin.orders.courier', ['orders' => CustomerOrder::withTrashed()->where('payment_status', 'with_courier')->withSum(['transactions as receivable' => fn ($q) => $q->effective()->where('type', 'courier_receivable')], 'amount_cents')->orderBy('delivered_on')->get(), 'settlements' => CourierSettlement::with('orders')->latest('id')->paginate(20)]);
    }

    public function settle(Request $r, CourierSettlementService $s)
    {
        $d = $r->validate(['orders' => 'required|array|min:1', 'orders.*' => 'integer|distinct|exists:customer_orders,id', 'received' => 'required|string', 'account_id' => 'required|exists:accounts,id', 'occurred_on' => 'required|date_format:Y-m-d', 'idempotency_key' => 'required|uuid', 'confirm_surplus' => 'nullable|accepted']);
        $s->settle($d['orders'], Money::parse($d['received']), (int) $d['account_id'], $d['occurred_on'], $d['idempotency_key'], $r->boolean('confirm_surplus'));

        return back()->with('success', 'تم تسجيل التسوية.');
    }

    public function reverseSettlement(Request $r, CourierSettlement $settlement, CourierSettlementService $s)
    {
        $d = $r->validate(['reason' => 'required|string|max:3000']);
        $s->reverse($settlement, $d['reason']);

        return back()->with('success', 'تم عكس التسوية.');
    }

    public function customers(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100']);
        $q = Customer::query();
        if ($r->user()->restrictToOwnCustody()) {
            $q->whereHas('orders', fn ($q) => $q->forEmployee($r->user()->employee?->id));
        }
        if ($term = $d['q'] ?? null) {
            $q->where(fn ($q) => $q->where('phone', 'like', '%'.Customer::normalizePhone($term).'%')->orWhere('name', 'like', "%$term%"));
        }

        return view('admin.orders.customers', ['customers' => $q->withCount(['orders' => fn ($o) => $o->when($r->user()->restrictToOwnCustody(), fn ($o) => $o->forEmployee($r->user()->employee?->id))])->withSum(['orders' => fn ($o) => $o->when($r->user()->restrictToOwnCustody(), fn ($o) => $o->forEmployee($r->user()->employee?->id))], 'total_cents')->latest('id')->paginate(30)]);
    }

    public function customer(Request $r, Customer $customer)
    {
        $q = $customer->orders();
        if ($r->user()->restrictToOwnCustody()) {
            $q->forEmployee($r->user()->employee?->id);
            abort_unless((clone $q)->exists(), 403);
        }

        return view('admin.orders.customer', ['customer' => $customer, 'orders' => $q->latest('id')->get()]);
    }

    public function lookup(Request $r)
    {
        $d = $r->validate(['phone' => 'required|string|max:30']);
        $q = Customer::where('phone', Customer::normalizePhone($d['phone']));
        if ($r->user()->restrictToOwnCustody()) {
            $q->whereHas('orders', fn ($q) => $q->forEmployee($r->user()->employee?->id));
        }
        $c = $q->first();

        return response()->json($c?->only(['name', 'phone', 'alternate_phone', 'address']));
    }
}
