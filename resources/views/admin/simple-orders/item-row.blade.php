<div class="simple-order-item" data-simple-order-item data-saved-image="{{ $row['image_url'] ?? '' }}">
    @foreach(['id', 'catalog_key', 'title', 'quantity', 'unit_price'] as $field)
        <input type="hidden" name="items[{{ $index }}][{{ $field }}]" value="{{ $row[$field] ?? '' }}" data-simple-field="{{ $field }}">
    @endforeach
    <input type="file" name="items[{{ $index }}][image]" data-simple-field="image" accept="image/jpeg,image/png,image/webp" hidden aria-label="صورة الصنف">
    <input type="checkbox" name="items[{{ $index }}][remove_image]" value="1" data-simple-field="remove_image" @checked(!empty($row['remove_image'])) hidden aria-label="حذف صورة الصنف">
    <button type="button" class="simple-line-summary" data-edit-line aria-label="تعديل الصنف">
        <span class="simple-line-thumb"><img data-simple-item-image src="{{ $row['image_url'] ?? '' }}" alt="" @if(empty($row['image_url'])) hidden @endif><i data-lucide="image" data-line-placeholder aria-hidden="true"></i></span>
        <span class="simple-line-caption"><strong data-simple-item-title>{{ $row['title'] ?? '' }}</strong><small data-simple-item-detail></small></span>
    </button>
    <strong class="simple-line-amount" data-simple-line-total>—</strong>
    <div class="simple-line-actions"><button type="button" class="btn btn-ghost btn-icon" data-edit-line aria-label="تعديل الصنف"><i data-lucide="pencil" aria-hidden="true"></i></button><button type="button" class="btn btn-ghost btn-icon" data-simple-remove aria-label="حذف الصنف"><i data-lucide="trash-2" aria-hidden="true"></i></button></div>
</div>
