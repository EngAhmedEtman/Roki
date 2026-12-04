@php
    $kind = $row['kind'] ?? 'design';
    $product = $kind === 'product';
    $savedImage = !empty($row['id']) ? $order->attachments->where('kind', 'image')->firstWhere('customer_order_item_id', (int) $row['id']) : null;
    $selectedDesign = $designs->firstWhere('id', (int) ($row['design_id'] ?? 0));
    $preview = $savedImage ? route('admin.orders.files.preview', [$order, $savedImage]) : $selectedDesign?->image_url;
    $canCosts = auth()->user()->can('orders.view_costs');
    $products ??= \App\Models\Product::where('is_active', true)->orderBy('name')->get();
@endphp
<article class="order-item-row order-quick-item" data-item-row>
    @if($product)<input data-field="kind" type="hidden" name="items[{{ $index }}][kind]" value="product">@endif
    @if(!empty($row['id']))<input data-field="id" type="hidden" name="items[{{ $index }}][id]" value="{{ $row['id'] }}">@endif
    <label class="order-image-picker" title="{{ $product ? 'صورة المنتج — اختياري' : 'رفع أو تغيير صورة التصميم' }}">
        <img data-image-preview @if($preview) src="{{ $preview }}" @else hidden @endif alt="معاينة الصورة">
        <span data-image-placeholder @if($preview) hidden @endif>+ صورة</span>
        <span class="order-image-caption">{{ $preview ? 'تغيير الصورة' : ($product ? 'اختيارية' : 'رفع صورة') }}</span>
        <input data-field="image" name="items[{{ $index }}][image]" type="file" accept="image/jpeg,image/png,image/webp" aria-label="{{ $product ? 'صورة المنتج — اختياري' : 'صورة التصميم' }}">
    </label>
    <div class="order-design-info">
        <strong data-item-number>{{ $product ? 'منتج' : (\App\Models\CustomerOrderItem::KINDS[$kind] ?? 'كارت') }}</strong>
        @if($product)
            <label>الصنف<select data-field="product_id" name="items[{{ $index }}][product_id]"><option value="">منتج غير مسجل — بدون مخزون</option>@foreach($products as $p)<option value="{{ $p->id }}" @if($canCosts) data-cost="{{ \App\Support\Money::number((int) $p->cost_cents) }}" @endif data-price="{{ \App\Support\Money::number($p->sale_price_cents ?? 0) }}" data-title="{{ $p->name }}" @selected(($row['product_id'] ?? '') == $p->id)>{{ $p->name }}@unless($p->track_stock) · عند الطلب @endunless</option>@endforeach</select></label>
            <label class="order-product-title">اسم المنتج<input data-field="title" name="items[{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" list="order-product-names" maxlength="255" required placeholder="شوكولاتة، فيونكة، سبحة أو أي منتج"></label>
            <small data-image-name></small>
        @else
            <label class="order-kind">نوع الطباعة<select data-field="kind" name="items[{{ $index }}][kind]">
                @foreach(\App\Models\CustomerOrderItem::PRINT_KINDS as $printKind)<option value="{{ $printKind }}" @selected($kind === $printKind)>{{ \App\Models\CustomerOrderItem::KINDS[$printKind] }}</option>@endforeach
            </select></label>
            <small data-image-name>{{ $row['title'] ?? '' }}</small>
        @endif
        <details class="order-item-options"><summary>{{ $product ? ($canCosts ? 'التكلفة والملاحظة' : 'ملاحظة — اختياري') : 'كود وتفاصيل'.($canCosts ? ' وتكلفة الطباعة' : '').' — اختياري' }}</summary>
            @if($product && $canCosts)
                <label>تكلفة القطعة على الأوردر ده<input data-field="unit_cost" name="items[{{ $index }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" type="text" data-money inputmode="decimal" dir="ltr" placeholder="تلقائي من سعر تكلفة المنتج"><small>سيبها فاضية = سعر تكلفة المنتج. لو كتبت رقم بيتحسب على الأوردر ده بس.</small></label>
            @endif
            @unless($product)
            <label>كود موجود<select data-field="design_id" name="items[{{ $index }}][design_id]"><option value="">بدون كود — صورة فقط</option>
                @foreach($designs as $design)<option value="{{ $design->id }}" data-title="{{ $design->title }}" data-image="{{ $design->image_url }}" @selected(($row['design_id'] ?? '') == $design->id)>{{ $design->title }}</option>@endforeach
                @if(!empty($row['design_id']) && !$selectedDesign)<option value="{{ $row['design_id'] }}" selected>{{ $row['title'] ?? 'تصميم محفوظ' }}</option>@endif
            </select></label>
            <label>اسم / كود يدوي<input data-field="title" name="items[{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" maxlength="255" placeholder="اختياري"></label>
            @if($canCosts)
                <label>تكلفة طباعة القطعة<input data-field="unit_cost" name="items[{{ $index }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" type="text" data-money inputmode="decimal" dir="ltr" placeholder="تلقائي من الإعدادات"><small>سيبها فاضية = سعر الطباعة من الإعدادات. لو كتبت رقم بيتحسب على الأوردر ده بس.</small></label>
            @endif
            @endunless
            <label>ملاحظة للبند<textarea data-field="notes" name="items[{{ $index }}][notes]" rows="2" maxlength="5000" placeholder="اختياري">{{ $row['notes'] ?? '' }}</textarea></label>
        </details>
    </div>
    <label>الكمية<input data-field="quantity" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? 50 }}" type="number" min="1" max="1000000" step="1" required inputmode="numeric"></label>
    <label>سعر القطعة<input data-field="unit_price" name="items[{{ $index }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" type="text" data-money required placeholder="جنيه" inputmode="decimal"></label>
    <div class="order-line-amount"><span>الإجمالي</span><output data-line-total>—</output></div>
    <button type="button" class="order-remove-item" data-remove-item aria-label="إزالة هذا البند" title="إزالة البند">×</button>
</article>
