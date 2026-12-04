@php
    $savedImage = !empty($row['id']) ? $order->attachments->where('kind', 'image')->firstWhere('customer_order_item_id', (int) $row['id']) : null;
    $selectedDesign = $designs->firstWhere('id', (int) ($row['design_id'] ?? 0));
    $preview = $savedImage ? route('admin.orders.files.preview', [$order, $savedImage]) : $selectedDesign?->image_url;
@endphp
<article class="order-item-row order-quick-item" data-item-row>
    @if(!empty($row['id']))<input data-field="id" type="hidden" name="items[{{ $index }}][id]" value="{{ $row['id'] }}">@endif
    <label class="order-image-picker" title="رفع أو تغيير صورة التصميم">
        <img data-image-preview @if($preview) src="{{ $preview }}" @else hidden @endif alt="معاينة التصميم">
        <span data-image-placeholder @if($preview) hidden @endif>+ صورة</span>
        <span class="order-image-caption">{{ $preview ? 'تغيير الصورة' : 'رفع صورة' }}</span>
        <input data-field="image" name="items[{{ $index }}][image]" type="file" accept="image/jpeg,image/png,image/webp" aria-label="صورة التصميم">
    </label>
    <div class="order-design-info">
        <strong data-item-number>التصميم</strong><small data-image-name>{{ $row['title'] ?? '' }}</small>
        <details class="order-item-options"><summary>كود أو تفاصيل — اختياري</summary>
            <label>كود موجود<select data-field="design_id" name="items[{{ $index }}][design_id]"><option value="">بدون كود — صورة فقط</option>
                @foreach($designs as $design)<option value="{{ $design->id }}" data-title="{{ $design->title }}" data-image="{{ $design->image_url }}" @selected(($row['design_id'] ?? '') == $design->id)>{{ $design->title }}</option>@endforeach
                @if(!empty($row['design_id']) && !$selectedDesign)<option value="{{ $row['design_id'] }}" selected>{{ $row['title'] ?? 'تصميم محفوظ' }}</option>@endif
            </select></label>
            <label>اسم / كود يدوي<input data-field="title" name="items[{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" maxlength="255" placeholder="اختياري"></label>
            <label>ملاحظة للتصميم<textarea data-field="notes" name="items[{{ $index }}][notes]" rows="2" maxlength="5000" placeholder="اختياري">{{ $row['notes'] ?? '' }}</textarea></label>
        </details>
    </div>
    <label>الكمية<input data-field="quantity" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? 50 }}" type="number" min="1" max="1000000" step="1" required inputmode="numeric"></label>
    <label>سعر القطعة<input data-field="unit_price" name="items[{{ $index }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" type="number" min="0" step="0.01" required placeholder="جنيه" inputmode="decimal"></label>
    <div class="order-line-amount"><span>الإجمالي</span><output data-line-total>—</output></div>
    <button type="button" class="order-remove-item" data-remove-item aria-label="إزالة هذا التصميم" title="إزالة التصميم">×</button>
</article>
