<div class="simple-order-item" data-simple-order-item>
    <div class="simple-order-item-main">
        <div class="field"><label class="field__label" for="so-catalog-{{ $index }}">الصنف</label><select id="so-catalog-{{ $index }}" name="items[{{ $index }}][catalog_key]" data-simple-field="catalog_key"><option value="custom">صنف يدوي / غير مسجل</option>
            @foreach(collect($catalog)->groupBy('group', true) as $group => $options)<optgroup label="{{ $group }}">@foreach($options as $key => $option)<option value="{{ $key }}" @selected(($row['catalog_key'] ?? 'custom') === $key)>{{ $option['title'] }}</option>@endforeach</optgroup>@endforeach
            @if(! empty($row['catalog_key']) && $row['catalog_key'] !== 'custom' && ! isset($catalog[$row['catalog_key']]))<option value="{{ $row['catalog_key'] }}" selected>{{ $row['title'] }} (محفوظ)</option>@endif
        </select></div>
        <div class="field" data-simple-custom-name><label class="sr-only" for="so-title-{{ $index }}">اسم أو تفاصيل الصنف</label><input id="so-title-{{ $index }}" name="items[{{ $index }}][title]" value="{{ $row['title'] ?? '' }}" data-simple-field="title" required maxlength="255" placeholder="اسم الصنف أو وصفه…"></div>
    </div>
    <div class="field"><label class="field__label" for="so-qty-{{ $index }}">الكمية</label><input id="so-qty-{{ $index }}" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? '1' }}" data-simple-field="quantity" inputmode="numeric" required dir="ltr"></div>
    <div class="field"><label class="field__label" for="so-price-{{ $index }}">سعر الوحدة</label><input id="so-price-{{ $index }}" name="items[{{ $index }}][unit_price]" value="{{ $row['unit_price'] ?? '' }}" data-simple-field="unit_price" data-money inputmode="decimal" required dir="ltr" placeholder="0"></div>
    <div class="simple-order-line-total"><span>الإجمالي</span><strong data-simple-line-total>—</strong></div>
    <button type="button" class="btn btn-ghost btn-icon" data-simple-remove aria-label="حذف البند"><i data-lucide="trash-2" aria-hidden="true"></i></button>
</div>
