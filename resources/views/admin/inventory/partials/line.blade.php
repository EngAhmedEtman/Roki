<tr data-line>
    <td>
        <div class="field">
            <select name="items[{{ $index }}][product_id]" data-line-product aria-label="الصنف" @error("items.$index.product_id") aria-invalid="true" @enderror>
                <option value="">اختر الصنف</option>
                @foreach($lineProducts as $product)
                    <option value="{{ $product->id }}" data-unit="{{ $product->unit }}" data-cost="{{ \App\Support\Money::number((int) $product->cost_cents) }}" @if($stock !== null) data-stock="{{ $stock[$product->id] ?? 0 }}" @endif @selected((string) ($row['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}@unless($product->track_stock) (عند الطلب)@endunless</option>
                @endforeach
            </select>
            <span class="field__hint" data-line-stock></span>
        </div>
    </td>
    <td>
        <div class="field">
            <div class="input-group">
                <input type="number" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? '' }}" min="1" inputmode="numeric" data-line-qty aria-label="الكمية" @error("items.$index.quantity") aria-invalid="true" @enderror>
                <span class="input-group__addon" data-line-unit></span>
            </div>
        </div>
    </td>
    @if($withCost)
        <td>
            <div class="field">
                <input name="items[{{ $index }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" inputmode="decimal" dir="ltr" data-money data-line-cost placeholder="0" aria-label="سعر الوحدة" @error("items.$index.unit_cost") aria-invalid="true" @enderror>
            </div>
        </td>
    @endif
    @if($locations)
        <td>
            <div class="field">
                <select name="items[{{ $index }}][stock_location_id]" aria-label="المخزن">
                    @foreach($locations as $id => $name)<option value="{{ $id }}" @selected((string) ($row['stock_location_id'] ?? $defaultLocation) === (string) $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
        </td>
    @endif
    @if($withCost)<td class="lines-total num" data-line-total>—</td>@endif
    <td><button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" data-line-remove aria-label="حذف السطر"><i data-lucide="trash-2"></i></button></td>
</tr>
