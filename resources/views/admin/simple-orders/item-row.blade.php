<div class="simple-order-item" data-simple-order-item>
    <div class="simple-order-item-main">
        <input type="hidden" name="items[{{ $index }}][id]" value="{{ $row['id'] ?? '' }}" data-simple-field="id">
        <input type="hidden" name="items[{{ $index }}][catalog_key]" value="{{ $row['catalog_key'] ?? '' }}" data-simple-field="catalog_key">
        <input type="hidden" name="items[{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" data-simple-field="title">
        <span class="field__label">الصنف</span><button type="button" class="simple-item-choice" data-pick-simple-item aria-haspopup="dialog"><img data-simple-item-image src="{{ $row['image_url'] ?? ($catalog[$row['catalog_key'] ?? '']['image_url'] ?? '') }}" alt="" @if(empty($row['image_url']) && empty($catalog[$row['catalog_key'] ?? '']['image_url'])) hidden @endif><span data-simple-item-title>{{ $row['title'] ?? 'اختار صنف من الستوك اليدوي' }}</span><span aria-hidden="true">⌄</span></button>
    </div>
    <div class="field"><label class="field__label" for="so-qty-{{ $index }}">الكمية</label><input id="so-qty-{{ $index }}" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? '1' }}" data-simple-field="quantity" inputmode="numeric" required dir="ltr"></div>
    <div class="field"><label class="field__label" for="so-price-{{ $index }}">سعر الوحدة</label><input id="so-price-{{ $index }}" name="items[{{ $index }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" data-simple-field="unit_price" data-money inputmode="decimal" required dir="ltr" placeholder="0"></div>
    <div class="simple-order-line-total"><span>الإجمالي</span><strong data-simple-line-total>—</strong></div>
    <button type="button" class="btn btn-ghost btn-icon" data-simple-remove aria-label="حذف البند"><i data-lucide="trash-2" aria-hidden="true"></i></button>
</div>
