<?php

namespace App\Services;

use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Models\Design;
use App\Models\OrderAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    public static function cents(string $value): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public function save(array $data, int $userId, ?CustomerOrder $existing = null): CustomerOrder
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($data, $userId, $existing, &$stored) {
                $order = $existing ? CustomerOrder::lockForUpdate()->findOrFail($existing->id) : new CustomerOrder;
                if ($existing && $order->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['version' => 'الطلب اتعدل من نافذة تانية. افتح أحدث نسخة قبل الحفظ.']);
                }
                $subtotal = 0;
                foreach ($data['items'] as $row) {
                    $subtotal += (int) $row['quantity'] * self::cents($row['unit_price']);
                }
                $discount = self::cents($data['discount']);
                $shipping = self::cents($data['shipping']);
                $paid = self::cents($data['paid']);
                if ($discount > $subtotal) {
                    throw ValidationException::withMessages(['discount' => 'الخصم لا يمكن أن يزيد عن قيمة بنود الطلب.']);
                }
                $total = $subtotal - $discount + $shipping;
                if ($total > 9_000_000_000_000_000) {
                    throw ValidationException::withMessages(['items' => 'قيمة الطلب أكبر من الحد المسموح للحساب. راجع الكميات والأسعار.']);
                }
                if ($paid > $total) {
                    throw ValidationException::withMessages(['paid' => 'المدفوع لا يمكن أن يزيد عن إجمالي الطلب.']);
                }
                $order->fill(collect($data)->only(['customer_name', 'phone', 'alternate_phone', 'address', 'aramex_code', 'status', 'delivery_date', 'notes'])->all());
                $order->fill(['subtotal_cents' => $subtotal, 'discount_cents' => $discount, 'shipping_cents' => $shipping, 'total_cents' => $total, 'paid_cents' => $paid, 'version' => $existing ? $order->version + 1 : 1])->save();
                $kept = [];
                foreach ($data['items'] as $index => $row) {
                    $item = ! empty($row['id']) ? $order->items()->find($row['id']) : new CustomerOrderItem(['customer_order_id' => $order->id]);
                    if (! $item) {
                        throw ValidationException::withMessages(['items' => 'أحد البنود لا يتبع هذا الطلب.']);
                    }
                    $kind = $row['kind'] ?? $item->kind ?? 'design';
                    $designId = $kind === 'design' ? ($row['design_id'] ?? null) : null;
                    $newDesign = $item->design_id != $designId;
                    $design = $designId ? Design::with('media')->find($designId) : null;
                    $title = trim($row['title'] ?? '') ?: ($design?->title ?: $item->title);
                    if (! $title && ($row['image'] ?? null) instanceof UploadedFile) {
                        $title = Str::limit(pathinfo($row['image']->getClientOriginalName(), PATHINFO_FILENAME), 200, '');
                    }
                    $item->fill(collect($row)->only(['quantity', 'notes'])->all());
                    $item->kind = $kind;
                    $item->design_id = $designId;
                    $item->title = $title ?: 'تصميم '.($index + 1);
                    $item->fill(['unit_price_cents' => self::cents($row['unit_price']), 'total_cents' => (int) $row['quantity'] * self::cents($row['unit_price']), 'position' => $index])->save();
                    $kept[] = $item->id;
                    if (($row['image'] ?? null) instanceof UploadedFile) {
                        $this->attach($order, $item, $row['image'], true, $stored);
                    }
                    if ($newDesign && $designId && empty($row['image'])) {
                        $source = $design?->media?->path ?? $design?->getRawOriginal('image');
                        $disk = $design?->media?->disk ?? 'public';
                        if ($source && Storage::disk($disk)->exists($source)) {
                            $path = Storage::disk($disk)->path($source);
                            $mime = mime_content_type($path);
                            if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                                $this->attach($order, $item, new UploadedFile($path, 'تصميم '.$design->title.'.'.pathinfo($source, PATHINFO_EXTENSION), $mime, null, true), true, $stored);
                            }
                        }
                    }
                }
                // Print files belong to the whole order, including PDFs saved by the older form.
                $order->attachments()->withTrashed()->where('kind', 'pdf')->whereNotNull('customer_order_item_id')->update(['customer_order_item_id' => null]);
                foreach ($data['pdfs'] ?? [] as $pdf) {
                    $this->attach($order, null, $pdf, false, $stored);
                }
                $order->items()->whereNotIn('id', $kept)->delete();
                $this->revision($order, $userId, $existing ? 'تعديل الطلب' : 'إنشاء الطلب');

                return $order->refresh();
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    private function attach(CustomerOrder $order, ?CustomerOrderItem $item, UploadedFile $file, bool $public, array &$stored): void
    {
        $mime = $file->getMimeType();
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime] ?? null;
        if (! $extension) {
            throw ValidationException::withMessages(['items' => 'نوع الملف غير مسموح. ارفع صورة JPG أو PNG أو WebP أو ملف PDF.']);
        }
        $id = (string) Str::uuid();
        $path = $file->storeAs('orders/'.$order->id, $id.'.'.$extension, 'local');
        if (! $path) {
            throw new \RuntimeException('تعذّر حفظ الملف.');
        }
        $stored[] = $path;
        OrderAttachment::create(['id' => $id, 'customer_order_id' => $order->id, 'customer_order_item_id' => $item?->id,
            'name' => Str::limit(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $file->getClientOriginalName()), 180, ''),
            'path' => $path, 'mime_type' => $mime, 'kind' => $extension === 'pdf' ? 'pdf' : 'image', 'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()), 'is_public' => $public]);
    }

    public function revision(CustomerOrder $order, int $userId, string $action): void
    {
        $snapshot = $order->fresh()->toArray();
        $snapshot['items'] = $order->items()->get()->toArray();
        $snapshot['files'] = $order->attachments()->withTrashed()->get(['id', 'name', 'kind', 'is_public', 'deleted_at'])->toArray();
        $order->revisions()->create(['version' => $order->version, 'user_id' => $userId, 'action' => $action, 'snapshot' => $snapshot]);
    }
}
