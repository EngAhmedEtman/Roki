<?php

namespace App\Services\Orders;

use App\Models\Design;
use App\Models\ManualStockItem;
use App\Models\Product;
use App\Models\SimpleOrder;
use App\Services\ActivityLogger;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SimpleOrderService
{
    public const MAX_CENTS = 99999999999999;

    /** These are read-only choices; each saved line keeps its own name and price. */
    public function catalog(): array
    {
        $catalog = [];
        foreach (Design::where('is_active', true)->ordered()->get(['id', 'title']) as $design) {
            $catalog['design:'.$design->id] = ['title' => $design->title, 'price' => '', 'group' => 'التصميمات'];
        }
        foreach (ManualStockItem::orderBy('name')->get(['id', 'name']) as $item) {
            $catalog['manual:'.$item->id] = ['title' => $item->name, 'price' => '', 'group' => 'أصناف الستوك اليدوي'];
        }
        foreach (Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'sale_price_cents']) as $product) {
            $catalog['product:'.$product->id] = ['title' => $product->name, 'price' => Money::number($product->sale_price_cents ?? 0), 'group' => 'المنتجات'];
        }

        return $catalog;
    }

    public function save(array $data, ?SimpleOrder $order = null): SimpleOrder
    {
        try {
            return DB::transaction(function () use ($data, $order) {
                $hashData = collect($data)->except(['idempotency_key', 'version'])->all();
                $hash = hash('sha256', json_encode($hashData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                if (! $order) {
                    $existing = SimpleOrder::where('creation_key', $data['idempotency_key'])->first();
                    if ($existing) {
                        if ($existing->request_hash !== $hash) {
                            throw ValidationException::withMessages(['items' => 'طلب الحفظ مستخدم ببيانات مختلفة. حدّث الصفحة.']);
                        }

                        return $existing;
                    }
                } else {
                    $order = SimpleOrder::lockForUpdate()->findOrFail($order->id);
                    if ($order->version !== (int) $data['version']) {
                        throw ValidationException::withMessages(['version' => 'الأوردر اتعدل في صفحة أخرى. افتح آخر نسخة قبل الحفظ.']);
                    }
                }
                $catalog = $this->catalog();
                $savedKeys = $order?->items()->pluck('catalog_key')->filter()->all() ?? [];
                $items = [];
                $subtotal = 0;
                foreach (array_values($data['items']) as $index => $item) {
                    $key = $item['catalog_key'] ?? 'custom';
                    if ($key !== 'custom' && ! isset($catalog[$key]) && ! in_array($key, $savedKeys, true)) {
                        throw ValidationException::withMessages(['items.'.$index.'.catalog_key' => 'الصنف لم يعد متاحًا. اختار صنفًا آخر أو اكتب اسمًا يدويًا.']);
                    }
                    $price = Money::parse($item['unit_price']);
                    $quantity = (int) $item['quantity'];
                    if ($quantity < 1 || ($price > 0 && $quantity > intdiv(self::MAX_CENTS, $price))) {
                        throw ValidationException::withMessages(['items.'.$index.'.unit_price' => 'إجمالي البند أكبر من الحد المسموح.']);
                    }
                    $total = $price * $quantity;
                    if ($subtotal > self::MAX_CENTS - $total) {
                        throw ValidationException::withMessages(['items' => 'إجمالي الأوردر أكبر من الحد المسموح.']);
                    }
                    $subtotal += $total;
                    $items[] = ['catalog_key' => $key, 'title' => $item['title'], 'quantity' => $quantity, 'unit_price_cents' => $price, 'total_cents' => $total, 'position' => $index];
                }
                $shipping = Money::parse($data['shipping']);
                $discount = Money::parse($data['discount']);
                $extra = Money::parse($data['extra']);
                if ($subtotal > self::MAX_CENTS - $shipping || $subtotal + $shipping > self::MAX_CENTS - $extra) {
                    throw ValidationException::withMessages(['shipping' => 'الإجمالي يتجاوز الحد المسموح.']);
                }
                $total = $subtotal + $shipping + $extra - $discount;
                if ($total < 0) {
                    throw ValidationException::withMessages(['discount' => 'الخصم أكبر من إجمالي الأوردر.']);
                }
                $new = $order === null;
                $order ??= new SimpleOrder;
                $order->fill(collect($data)->only(['customer_name', 'phone', 'alternate_phone', 'address', 'delivery_date', 'status', 'notes'])->all());
                $order->fill(['subtotal_cents' => $subtotal, 'shipping_cents' => $shipping, 'discount_cents' => $discount, 'extra_cents' => $extra, 'total_cents' => $total]);
                if ($new) {
                    $order->fill(['creation_key' => $data['idempotency_key'], 'request_hash' => $hash, 'created_by' => auth()->id()]);
                } else {
                    $order->version++;
                }
                $order->save();
                $order->items()->delete();
                $order->items()->createMany($items);
                ActivityLogger::log('simple_order.saved', $order);

                return $order;
            }, 5);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = SimpleOrder::where('creation_key', $data['idempotency_key'])->first();
            if ($existing && $existing->request_hash === hash('sha256', json_encode(collect($data)->except(['idempotency_key', 'version'])->all(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))) {
                return $existing;
            }
            throw ValidationException::withMessages(['items' => 'تعذر حفظ الطلب المكرر. حدّث الصفحة.']);
        }
    }
}
