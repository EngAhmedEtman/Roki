<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Models\Design;
use App\Models\LedgerCategory;
use App\Models\OrderAttachment;
use App\Models\PackagingTemplate;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\StockLocation;
use App\Services\Finance\LedgerService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseService;
use App\Services\Orders\CommissionService;
use App\Services\Orders\OrderFinanceService;
use App\Support\CairoDate;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerOrderService
{
    public static function cents(string $value): int
    {
        return Money::parse($value);
    }

    public function save(array $data, int $userId, ?CustomerOrder $existing = null): CustomerOrder
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($data, $userId, $existing, &$stored) {
                if (! $existing && ! empty($data['idempotency_key']) && ($old = CustomerOrder::where('idempotency_key', $data['idempotency_key'])->first())) {
                    return $old;
                }
                $order = $existing ? CustomerOrder::lockForUpdate()->findOrFail($existing->id) : new CustomerOrder;
                if ($existing && $order->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['version' => 'الطلب اتعدل من نافذة تانية. افتح أحدث نسخة قبل الحفظ.']);
                }
                $finance = app(OrderFinanceService::class);
                if ($existing) {
                    $finance->assertMutable($order);
                    if ($order->delivered_on) {
                        foreach (['delivery_method', 'delivery_employee_id', 'courier_account_id'] as $field) {
                            if (array_key_exists($field, $data) && $data[$field] != $order->$field) {
                                throw ValidationException::withMessages([$field => 'اعكس التسليم قبل تغيير جهة التحصيل.']);
                            }
                        }
                    }
                }
                $desiredStatus = $data['status'];
                if ($desiredStatus === 'completed' && $order->status !== 'completed') {
                    throw ValidationException::withMessages(['status' => 'اكتمال الطلب يتم تلقائيًا بعد التسليم والتحصيل.']);
                }
                if ($desiredStatus === 'cancelled' && $order->status !== 'cancelled') {
                    throw ValidationException::withMessages(['status' => 'استخدم زر الإلغاء لتحديد مصير العربون.']);
                }
                if ($order->delivered_on && $desiredStatus !== $order->status) {
                    throw ValidationException::withMessages(['status' => 'استخدم إجراء عكس التسليم أولًا.']);
                }
                if ($existing && ! auth()->user()?->can('orders.status') && $desiredStatus !== $order->status) {
                    abort(403);
                }
                $subtotal = 0;
                foreach ($data['items'] as $row) {
                    $subtotal += (int) $row['quantity'] * self::cents($row['unit_price']);
                }
                $discount = self::cents($data['discount']);
                $shipping = self::cents($data['shipping']);
                $paid = $existing ? $order->paid_cents : self::cents($data['paid']);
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
                if ($existing && $order->delivered_on && $total !== $order->total_cents) {
                    throw ValidationException::withMessages(['items' => 'لا يمكن تغيير إجمالي طلب تم تسليمه. اعكس التسليم أولًا.']);
                }
                $customer = Customer::updateOrCreate(['phone' => Customer::normalizePhone($data['phone'])], ['name' => $data['customer_name'], 'address' => $data['address'], 'alternate_phone' => $data['alternate_phone'] ?? null]);
                if (! $existing) {
                    $order->idempotency_key = $data['idempotency_key'] ?? null;
                }
                $order->customer_id = $customer->id;
                $order->source = $data['source'] ?? $order->source ?? 'other';
                $order->delivery_method = $data['delivery_method'] ?? $order->delivery_method ?? 'aramex';
                $order->delivery_employee_id = $order->delivery_method === 'employee' ? ($data['delivery_employee_id'] ?? $order->delivery_employee_id) : null;
                $staff = auth()->user()?->employee;
                if (! $existing) {
                    // The employee who takes the order owns it (commission); managers may pick someone else.
                    $order->sales_employee_id = $staff?->id;
                }
                if (array_key_exists('sales_employee_id', $data) && auth()->user()?->can('employees.view')) {
                    $order->sales_employee_id = $data['sales_employee_id'] ?: null;
                }
                if (auth()->user()?->restrictToOwnCustody()) {
                    abort_unless($staff && $staff->is_active, 403);
                    // An employee only delivers as themselves, from their own custody; other orders ship from the main store.
                    if ($order->delivery_method === 'employee') {
                        $order->delivery_employee_id = $staff->id;
                        $data['stock_location_id'] = $staff->stockLocation?->id;
                    } else {
                        $data['stock_location_id'] = $order->stock_location_id ?? StockLocation::where('is_default', true)->value('id');
                    }
                }
                if ($order->stock_deducted_at && ! empty($data['stock_location_id']) && $data['stock_location_id'] != $order->stock_location_id) {
                    throw ValidationException::withMessages(['stock_location_id' => 'لا يمكن تغيير المخزن بعد الخصم.']);
                }
                $order->stock_location_id = $data['stock_location_id'] ?? $order->stock_location_id ?? StockLocation::where('is_default', true)->value('id');
                $order->courier_account_id = $data['courier_account_id'] ?? $order->courier_account_id;
                $canSeeCosts = (bool) auth()->user()?->can('orders.view_costs');
                if ($canSeeCosts && ! empty($data['print_supplier_id'])) {
                    $order->print_supplier_id = $data['print_supplier_id'];
                }
                $order->print_supplier_id ??= Setting::where('key', 'default_print_supplier_id')->value('value') ?: null;
                if (! $order->print_supplier_id) {
                    $printShops = Supplier::where('type', 'print')->where('is_active', true)->limit(2)->pluck('id');
                    $order->print_supplier_id = $printShops->count() === 1 ? $printShops->first() : null;
                }
                $printDefaults = ['design' => (int) Setting::where('key', 'card_print_cost_cents')->value('value'), 'sticker' => (int) Setting::where('key', 'sticker_print_cost_cents')->value('value')];
                $order->status = $desiredStatus === 'delivered' ? ($existing ? $order->getOriginal('status') : 'new') : $desiredStatus;
                $order->fill(['subtotal_cents' => $subtotal, 'discount_cents' => $discount, 'shipping_cents' => $shipping, 'total_cents' => $total, 'version' => $existing ? $order->version + 1 : 1])->save();
                $kept = [];
                foreach ($data['items'] as $index => $row) {
                    $item = ! empty($row['id']) ? $order->items()->find($row['id']) : new CustomerOrderItem(['customer_order_id' => $order->id]);
                    if (! $item) {
                        throw ValidationException::withMessages(['items' => 'أحد البنود لا يتبع هذا الطلب.']);
                    }
                    $kind = $row['kind'] ?? $item->kind ?? 'design';
                    $kindChanged = $item->exists && $item->kind !== $kind;
                    $designId = in_array($kind, CustomerOrderItem::PRINT_KINDS, true) ? ($row['design_id'] ?? null) : null;
                    $newDesign = $item->design_id != $designId;
                    $design = $designId ? Design::with('media')->find($designId) : null;
                    $title = trim($row['title'] ?? '') ?: ($design?->title ?: $item->title);
                    if (! $title && ($row['image'] ?? null) instanceof UploadedFile) {
                        $title = Str::limit(pathinfo($row['image']->getClientOriginalName(), PATHINFO_FILENAME), 200, '');
                    }
                    $item->fill(collect($row)->only(['quantity', 'notes'])->all());
                    $item->kind = $kind;
                    $productId = $kind === 'product' ? ($row['product_id'] ?? null) : null;
                    if ($kind === 'product') {
                        // Product cost is taken from the product when the order uses it.
                        if ($item->product_id != $productId || $kindChanged) {
                            $item->unit_cost_cents = null;
                        }
                    } elseif ($canSeeCosts && isset($row['unit_cost']) && $row['unit_cost'] !== '') {
                        $item->unit_cost_cents = self::cents($row['unit_cost']);
                    } elseif ($item->unit_cost_cents === null || $kindChanged) {
                        $item->unit_cost_cents = $printDefaults[$kind];
                    }
                    $item->product_id = $productId;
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
                // Cards and stickers are printed for this order only: their cost is the sum of the printed lines.
                $order->print_cost_cents = (int) $order->items()->whereIn('kind', CustomerOrderItem::PRINT_KINDS)->selectRaw('COALESCE(SUM(quantity * unit_cost_cents), 0) AS cost')->value('cost');
                $order->save();
                if (array_key_exists('supplies', $data) || ! empty($data['supplies_present']) || ! empty($data['packaging_template_id'])) {
                    $supplyRows = $data['supplies'] ?? [];
                    if (! empty($data['packaging_template_id'])) {
                        $supplyRows = PackagingTemplate::findOrFail($data['packaging_template_id'])->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity])->all();
                    }
                    $oldCosts = $order->supplies()->pluck('unit_cost_cents', 'product_id');
                    $order->supplies()->delete();
                    foreach ($supplyRows as $supply) {
                        $order->supplies()->create(['product_id' => (int) $supply['product_id'], 'quantity' => (int) $supply['quantity'], 'unit_cost_cents' => $oldCosts[$supply['product_id']] ?? null]);
                    }
                }
                app(PurchaseService::class)->printBill($order);
                if (! $existing && $paid > 0) {
                    if (empty($data['payment_account_id'])) {
                        throw ValidationException::withMessages(['payment_account_id' => 'حدد حساب العربون.']);
                    }
                    $account = Account::findOrFail($data['payment_account_id']);
                    abort_unless(auth()->user()?->canReceiveInto($account), 403);
                    $finance->recordPayment($order, $paid, $account->id, CairoDate::today(), $data['idempotency_key']);
                }
                if (isset($data['actual_shipping']) && auth()->user()?->can('orders.view_costs')) {
                    $cost = self::cents($data['actual_shipping']);
                    $category = LedgerCategory::where('key', 'shipping')->value('id');
                    $old = $order->transactions()->effective()->where('type', 'expense')->where('ledger_category_id', $category)->first();
                    if (! $old || $old->amount_cents !== $cost || $old->from_account_id != ($data['shipping_account_id'] ?? null)) {
                        if ($old) {
                            app(LedgerService::class)->reverse($old, 'تعديل شحن الطلب');
                        }
                        if ($cost > 0) {
                            app(LedgerService::class)->record('expense', ['customer_order_id' => $order->id, 'ledger_category_id' => $category, 'from_account_id' => $data['shipping_account_id'] ?? null, 'amount_cents' => $cost]);
                        }
                    }
                }
                if ($order->stock_deducted_at || in_array($desiredStatus, ['ready', 'shipped', 'delivered', 'completed'], true)) {
                    app(InventoryService::class)->deductForOrder($order);
                }
                if ($desiredStatus === 'delivered' && ! $order->delivered_on) {
                    $finance->markDelivered($order, CairoDate::today(), $data['payment_account_id'] ?? null);
                }
                $finance->recalculate($order->refresh());
                if ($existing) {
                    // Edits after delivery (amounts or the sales employee) re-price the commission.
                    app(CommissionService::class)->sync($order->refresh(), true);
                }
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
        ActivityLogger::log('order.revised', $order, ['action' => $action, 'version' => $order->version]);
    }
}
