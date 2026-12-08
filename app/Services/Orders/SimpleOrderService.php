<?php

namespace App\Services\Orders;

use App\Models\ManualStockItem;
use App\Models\SimpleOrder;
use App\Services\ActivityLogger;
use App\Services\IndependentMediaService;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SimpleOrderService
{
    public const MAX_CENTS = 99999999999999;

    public function catalog(): array
    {
        return ManualStockItem::orderBy('name')->get()->mapWithKeys(fn ($item) => ['manual:'.$item->id => $this->catalogItem($item)])->all();
    }

    public function catalogItem(ManualStockItem $item): array
    {
        return ['title' => $item->name, 'unit' => $item->unit, 'price' => '', 'image_url' => $item->image_path ? route('admin.simple-orders.catalog-image', ['item' => $item, 'v' => $item->image_sha256]) : null];
    }

    private function requestHash(array $data): string
    {
        $values = collect($data)->except(['idempotency_key', 'version', 'pdfs'])->all();
        // Keep requests made before deposits were introduced replayable.
        if (isset($values['deposit']) && Money::parse($values['deposit']) === 0) {
            unset($values['deposit']);
        }
        foreach ($values['items'] as &$item) {
            if (isset($item['image'])) {
                $file = $item['image'];
                $item['image'] = [app(IndependentMediaService::class)->filename($file), $file->getSize(), hash_file('sha256', $file->getRealPath())];
            }
        }
        unset($item);
        if (! empty($data['pdfs'])) {
            $values['pdfs'] = array_map(fn ($file) => [app(IndependentMediaService::class)->filename($file), $file->getSize(), hash_file('sha256', $file->getRealPath())], $data['pdfs']);
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function save(array $data, ?SimpleOrder $order = null): SimpleOrder
    {
        $written = [];
        $hash = $this->requestHash($data);
        try {
            return DB::transaction(function () use ($data, $order, $hash, &$written) {
                Storage::disk('local')->delete($written);
                $written = [];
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
                $catalog = ManualStockItem::get()->keyBy(fn ($item) => 'manual:'.$item->id);
                $savedItems = $order?->items()->get()->keyBy('id') ?? collect();
                $remove = $data['remove_attachments'] ?? [];
                if (count($remove) !== ($order?->attachments()->whereIn('id', $remove)->count() ?? 0)) {
                    throw ValidationException::withMessages(['remove_attachments' => 'الملف المطلوب حذفه لا ينتمي لهذا الطلب.']);
                }
                $items = [];
                $subtotal = 0;
                foreach (array_values($data['items']) as $index => $item) {
                    $key = $item['catalog_key'] ?? 'custom';
                    $previous = isset($item['id']) ? $savedItems->get($item['id']) : null;
                    if ((! empty($item['id']) && ! $previous) || ($key !== 'custom' && ! isset($catalog[$key]) && (! $previous || $previous->catalog_key !== $key))) {
                        throw ValidationException::withMessages(['items.'.$index.'.catalog_key' => 'اختار صنفًا من الستوك اليدوي أو أضف صنفًا خاصًا بالطلب.']);
                    }
                    if (! empty($item['remove_image']) && isset($item['image'])) {
                        throw ValidationException::withMessages(['items.'.$index.'.image' => 'اختار إرفاق صورة جديدة أو حذف الصورة الحالية.']);
                    }
                    if ($key !== 'custom' && isset($item['image'])) {
                        throw ValidationException::withMessages(['items.'.$index.'.image' => 'إرفاق صورة التصميم متاح للكارت والاستيكر فقط.']);
                    }
                    $image = $previous && $previous->catalog_key === $key ? $previous->image_path : null;
                    if (! empty($item['remove_image'])) {
                        $image = null;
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
                    $items[] = ['catalog_key' => $key, 'title' => $item['title'], 'quantity' => $quantity, 'unit_price_cents' => $price, 'total_cents' => $total, 'position' => $index, 'image_path' => $image];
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
                $deposit = Money::parse($data['deposit'] ?? Money::number($order?->deposit_cents ?? 0));
                if ($deposit > $total) {
                    throw ValidationException::withMessages(['deposit' => 'العربون أكبر من إجمالي الأوردر.']);
                }
                $new = $order === null;
                $order ??= new SimpleOrder;
                $order->fill(collect($data)->only(['customer_name', 'phone', 'alternate_phone', 'address', 'delivery_date', 'status', 'notes', 'aramex_code'])->all());
                $order->fill(['subtotal_cents' => $subtotal, 'shipping_cents' => $shipping, 'discount_cents' => $discount, 'extra_cents' => $extra, 'total_cents' => $total, 'deposit_cents' => $deposit]);
                if ($new) {
                    $order->fill(['creation_key' => $data['idempotency_key'], 'request_hash' => $hash, 'created_by' => auth()->id()]);
                } else {
                    $order->version++;
                }
                $order->save();
                foreach (array_values($data['items']) as $index => $item) {
                    if (isset($item['image'])) {
                        $path = app(IndependentMediaService::class)->store($item['image'], 'simple-order-images');
                        $written[] = $path;
                        $items[$index]['image_path'] = $path;
                    }
                }
                $order->items()->delete();
                $order->items()->createMany($items);
                $order->attachments()->whereIn('id', $remove)->delete();
                foreach ($data['pdfs'] ?? [] as $file) {
                    $media = app(IndependentMediaService::class);
                    $path = $media->store($file, 'simple-orders/'.$order->id);
                    $written[] = $path;
                    $order->attachments()->create(['path' => $path, 'file_name' => $media->filename($file), 'sha256' => hash_file('sha256', $file->getRealPath()), 'size' => $file->getSize()]);
                }
                ActivityLogger::log('simple_order.saved', $order);

                return $order;
            }, 5);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($written);
            if (! $exception instanceof UniqueConstraintViolationException) {
                throw $exception;
            }
            $existing = SimpleOrder::where('creation_key', $data['idempotency_key'])->first();
            if ($existing && $existing->request_hash === $hash) {
                return $existing;
            }
            throw ValidationException::withMessages(['items' => 'تعذر حفظ الطلب المكرر. حدّث الصفحة.']);
        }
    }

    public function changeStatus(SimpleOrder $order, string $status, int $expectedVersion): SimpleOrder
    {
        if (! isset(SimpleOrder::STATUSES[$status])) {
            throw ValidationException::withMessages(['status' => 'اختار حالة صحيحة للطلب.']);
        }

        return DB::transaction(function () use ($order, $status, $expectedVersion) {
            $current = SimpleOrder::lockForUpdate()->findOrFail($order->id);
            if ($current->status === $status) {
                return $current;
            }
            if ($current->version !== $expectedVersion) {
                throw ValidationException::withMessages(['status' => 'بيانات الطلب اتغيرت. حدّث الصفحة قبل تغيير الحالة.']);
            }
            $previous = $current->status;
            $current->update(['status' => $status, 'version' => $current->version + 1]);
            ActivityLogger::log('simple_order.status_changed', $current, ['from' => $previous, 'to' => $status]);

            return $current;
        }, 5);
    }
}
