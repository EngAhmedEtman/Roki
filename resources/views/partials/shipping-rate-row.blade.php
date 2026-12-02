<div class="settings-price-row shipping-rate-row" data-settings-row>
    <div><label data-row-label="label" for="shipping-{{ $index }}-label">المناطق (اختياري)</label><input data-row-field="label" id="shipping-{{ $index }}-label" name="shipping_rates[{{ $index }}][label]" type="text" maxlength="100" value="{{ $rate['label'] ?? '' }}" placeholder="مثلاً: القاهرة والجيزة">@error('shipping_rates.'.$index.'.label')<p class="field-error">{{ $message }}</p>@enderror</div>
    <div><label data-row-label="price" for="shipping-{{ $index }}-price">سعر الشحن / ج.م.</label><input data-row-field="price" id="shipping-{{ $index }}-price" name="shipping_rates[{{ $index }}][price]" type="number" min="0" max="100000" step="0.01" inputmode="decimal" value="{{ $rate['price'] ?? '' }}" required>@error('shipping_rates.'.$index.'.price')<p class="field-error">{{ $message }}</p>@enderror</div>
    <button type="button" class="remove-price-row" data-remove-row aria-label="حذف سعر الشحن">حذف</button>
</div>
