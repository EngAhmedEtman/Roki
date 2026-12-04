<?php

namespace App\Services\Inventory;

use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Services\ActivityLogger;
use App\Services\Finance\PeriodLockService;
use App\Services\Orders\OrderFinanceService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function quantity(Product|int $product, ?int $location = null): int
    {
        return (int) StockMovement::where('product_id', $product instanceof Product ? $product->id : $product)->when($location !== null, fn ($q) => $q->where('stock_location_id', $location))->sum('quantity');
    }

    public function move(int $product, int $location, int $quantity, string $type, string $date, ?int $cost = null, array $extra = []): StockMovement
    {
        return DB::transaction(fn () => $this->writeMovement($product, $location, $quantity, $type, $date, $cost, $extra));
    }

    private function writeMovement(int $product, int $location, int $quantity, string $type, string $date, ?int $cost, array $extra): StockMovement
    {
        app(PeriodLockService::class)->assertOpen($date);
        $p = Product::lockForUpdate()->findOrFail($product);
        $l = StockLocation::findOrFail($location);
        if (((! $p->is_active || ! $l->is_active) && $type !== 'order_return') || ! $quantity) {
            $this->fail('الصنف أو المخزن موقوف، أو الكمية صفر.');
        }
        $available = $this->quantity($p, $location);
        if ($available + $quantity < 0) {
            $this->fail('المتاح من «'.$p->name.'» في '.$l->name.': '.$available);
        }

        return StockMovement::create($extra + ['group_id' => (string) Str::uuid(), 'product_id' => $product, 'stock_location_id' => $location, 'quantity' => $quantity, 'type' => $type, 'unit_cost_cents' => $cost ?? $p->avg_cost_cents, 'occurred_on' => $date, 'created_by' => auth()->id()]);
    }

    public function transfer(int $from, int $to, array $items, string $date, string $reason, ?string $key = null): void
    {
        DB::transaction(function () use ($from, $to, $items, $date, $reason, $key) {
            if ($key && ! $this->claim($key, 'stock.transfer')) {
                return;
            }
            if ($from === $to) {
                $this->fail('اختر مخزنين مختلفين.');
            }
            $group = (string) Str::uuid();
            foreach ($items as $row) {
                $qty = (int) $row['quantity'];
                if ($qty <= 0) {
                    $this->fail('الكمية يجب أن تكون موجبة.');
                }
                $a = $this->move((int) $row['product_id'], $from, -$qty, 'transfer_out', $date, null, ['group_id' => $group, 'reason' => $reason]);
                $this->move((int) $row['product_id'], $to, $qty, 'transfer_in', $date, $a->unit_cost_cents, ['group_id' => $group, 'reason' => $reason]);
            }
            ActivityLogger::log('stock.transferred', null, ['group_id' => $group]);
        });
    }

    public function adjust(int $location, array $counts, string $date, string $reason, ?string $key = null): void
    {
        if (! trim($reason)) {
            $this->fail('سبب الجرد مطلوب.');
        }
        DB::transaction(function () use ($location, $counts, $date, $reason, $key) {
            if ($key && ! $this->claim($key, 'stock.adjust')) {
                return;
            }
            $group = (string) Str::uuid();
            foreach ($counts as $id => $count) {
                if (! is_numeric($count) || (int) $count < 0 || (string) (int) $count !== (string) $count) {
                    $this->fail('الكمية الفعلية يجب أن تكون عددًا صحيحًا موجبًا أو صفرًا.');
                }
                $p = Product::lockForUpdate()->findOrFail($id);
                $difference = (int) $count - $this->quantity($p, $location);
                if ($difference) {
                    $this->move($p->id, $location, $difference, 'adjustment', $date, null, ['group_id' => $group, 'reason' => $reason]);
                }
            }
            ActivityLogger::log('stock.adjusted', null, ['group_id' => $group, 'reason' => $reason]);
        });
    }

    public function deductForOrder(CustomerOrder $order, ?string $date = null): void
    {
        DB::transaction(function () use ($order, $date) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            app(OrderFinanceService::class)->assertMutable($order);
            if ($order->cancelled_at) {
                $this->fail('الطلب ملغي.');
            }
            $date ??= CairoDate::today();
            $location = $order->stock_location_id ?? StockLocation::where('is_default', true)->value('id');
            $desired = [];
            $costs = [];
            foreach ($order->items()->whereNotNull('product_id')->get()->concat($order->supplies()->get()) as $row) {
                $p = Product::lockForUpdate()->findOrFail($row->product_id);
                if (! $p->track_stock) {
                    continue;
                }
                $cost = (int) ($row->unit_cost_cents ?? $p->avg_cost_cents);
                $row->update(['unit_cost_cents' => $cost]);
                $key = $p->id.':'.$cost;
                $desired[$key] = ($desired[$key] ?? 0) + $row->quantity;
                $costs[$key] = ['product' => $p->id, 'cost' => $cost];
            }
            $used = StockMovement::where('customer_order_id', $order->id)->selectRaw('product_id, unit_cost_cents, -SUM(quantity) AS used')->groupBy('product_id', 'unit_cost_cents')->get()->keyBy(fn ($r) => $r->product_id.':'.$r->unit_cost_cents);
            $group = (string) Str::uuid();
            foreach (array_unique(array_merge(array_keys($desired), $used->keys()->all())) as $key) {
                $before = (int) ($used[$key]->used ?? 0);
                $delta = ($desired[$key] ?? 0) - $before;
                if ($delta) {
                    $product = $costs[$key]['product'] ?? $used[$key]->product_id;
                    $cost = $costs[$key]['cost'] ?? $used[$key]->unit_cost_cents;
                    $this->move((int) $product, (int) $location, -$delta, $delta > 0 ? 'order_out' : 'order_return', $date, (int) $cost, ['group_id' => $group, 'customer_order_id' => $order->id]);
                }
            }
            $order->update(['stock_location_id' => $location, 'stock_deducted_at' => $order->stock_deducted_at ?? now()]);
            ActivityLogger::log('order.stock_updated', $order, ['group_id' => $group]);
        });
    }

    public function returnOrder(CustomerOrder $order, string $date): void
    {
        DB::transaction(function () use ($order, $date) {
            $rows = StockMovement::where('customer_order_id', $order->id)->selectRaw('product_id, stock_location_id, -SUM(quantity) AS used, unit_cost_cents AS cost')->groupBy('product_id', 'stock_location_id', 'unit_cost_cents')->get();
            foreach ($rows as $r) {
                if ($r->used > 0) {
                    $this->move($r->product_id, $r->stock_location_id, (int) $r->used, 'order_return', $date, (int) $r->cost, ['customer_order_id' => $order->id]);
                }
            }
        });
    }

    public function rebuildCosts(): void
    {
        DB::transaction(function () {
            foreach (Product::lockForUpdate()->get() as $p) {
                $qty = 0;
                $avg = 0;
                foreach ($p->movements()->orderBy('id')->get() as $m) {
                    if ($m->type === 'purchase' || ($m->quantity > 0 && $qty === 0 && $m->type === 'adjustment')) {
                        $avg = Money::divide($qty * $avg + $m->quantity * $m->unit_cost_cents, $qty + $m->quantity);
                    }
                    $qty += $m->quantity;
                }
                $p->update(['avg_cost_cents' => $avg]);
            }
        });
    }

    private function claim(string $key, string $operation): bool
    {
        if (! Str::isUuid($key)) {
            $this->fail('مفتاح العملية غير صحيح.');
        }
        if (DB::table('operation_keys')->where('key', $key)->exists()) {
            return false;
        }
        DB::table('operation_keys')->insert(['key' => $key, 'operation' => $operation, 'created_at' => now()]);

        return true;
    }

    private function fail(string $m): never
    {
        throw ValidationException::withMessages(['stock' => $m]);
    }
}
