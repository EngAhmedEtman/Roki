<?php

namespace App\Services\Inventory;

use App\Models\CustomerOrder;
use App\Models\LedgerTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\ActivityLogger;
use App\Services\Finance\LedgerService;
use App\Services\Finance\PeriodLockService;
use App\Services\Orders\OrderFinanceService;
use App\Support\CairoDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function purchase(int $supplier, array $items, string $date, string $key, int $paid = 0, ?int $account = null, ?string $reference = null): Purchase
    {
        return DB::transaction(function () use ($supplier, $items, $date, $key, $paid, $account, $reference) {
            if ($old = Purchase::where('idempotency_key', $key)->first()) {
                return $old;
            }
            app(PeriodLockService::class)->assertOpen($date);
            if (! Supplier::findOrFail($supplier)->is_active || ! $items) {
                throw ValidationException::withMessages(['purchase' => 'حدد موردًا وبنودًا.']);
            }
            $purchase = Purchase::create(['supplier_id' => $supplier, 'occurred_on' => $date, 'idempotency_key' => $key, 'total_cents' => 0, 'reference' => $reference, 'created_by' => auth()->id()]);
            $total = 0;
            $stock = app(InventoryService::class);
            foreach ($items as $row) {
                $p = Product::lockForUpdate()->findOrFail($row['product_id']);
                $qty = (int) $row['quantity'];
                $cost = $row['unit_cost_cents'];
                if ($qty <= 0 || ! is_int($cost) || $cost < 0) {
                    throw ValidationException::withMessages(['items' => 'كمية أو تكلفة غير صحيحة.']);
                }
                if ($cost > intdiv(9_000_000_000_000_000, $qty)) {
                    throw ValidationException::withMessages(['items' => 'قيمة البند تتجاوز الحد المسموح.']);
                }
                $line = $qty * $cost;
                $total += $line;
                // The latest purchase price becomes the product's cost for everything that follows.
                $p->update(['cost_cents' => $cost]);
                $location = $p->track_stock ? (int) $row['stock_location_id'] : $stock->defaultLocation();
                PurchaseItem::create(['purchase_id' => $purchase->id, 'product_id' => $p->id, 'stock_location_id' => $location, 'quantity' => $qty, 'unit_cost_cents' => $cost, 'total_cents' => $line]);
                $stock->move($p->id, $location, $qty, 'purchase', $date, $cost, ['purchase_id' => $purchase->id]);
            }
            if ($paid < 0 || $paid > $total) {
                throw ValidationException::withMessages(['paid' => 'المدفوع يتجاوز الفاتورة.']);
            }
            $purchase->update(['total_cents' => $total]);
            ActivityLogger::log('purchase.recorded', $purchase, ['total_cents' => $total]);
            SupplierBill::create(['supplier_id' => $supplier, 'type' => 'purchase', 'purchase_id' => $purchase->id, 'amount_cents' => $total, 'occurred_on' => $date, 'created_by' => auth()->id()]);
            if ($paid) {
                app(LedgerService::class)->record('supplier_payment', ['supplier_id' => $supplier, 'amount_cents' => $paid, 'from_account_id' => $account, 'occurred_on' => $date, 'idempotency_key' => $key]);
            }

            return $purchase;
        });
    }

    public function supplierBalance(int $supplier): int
    {
        return (int) SupplierBill::where('supplier_id', $supplier)->sum('amount_cents') - (int) LedgerTransaction::effective()->where('type', 'supplier_payment')->where('supplier_id', $supplier)->sum('amount_cents');
    }

    public function printBill(CustomerOrder $order): void
    {
        app(OrderFinanceService::class)->assertMutable($order);
        if ($order->print_cost_cents > 0 && $order->print_supplier_id) {
            $supplier = Supplier::findOrFail($order->print_supplier_id);
            if (! $supplier->is_active || $supplier->type !== 'print') {
                throw ValidationException::withMessages(['print_supplier_id' => 'حدد مطبعة نشطة.']);
            }
        }
        $bill = SupplierBill::withTrashed()->where('customer_order_id', $order->id)->where('type', 'print')->first();
        // Without a print shop the cost still counts in the order's profit; the payable is recorded once one is chosen.
        if ($order->print_cost_cents > 0 && $order->print_supplier_id) {
            if ($bill?->trashed()) {
                $bill->restore();
            }
            SupplierBill::updateOrCreate(['customer_order_id' => $order->id, 'type' => 'print'], ['supplier_id' => $order->print_supplier_id, 'amount_cents' => $order->print_cost_cents, 'occurred_on' => CairoDate::today(), 'created_by' => auth()->id()]);
        } elseif ($bill && ! $bill->trashed()) {
            $bill->delete();
        }
    }
}
