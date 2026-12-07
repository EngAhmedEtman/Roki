@extends('layouts.admin')
@section('title', $order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد')
@php
    use App\Support\Money;
    use Illuminate\Support\Str;
    $items = old('items', $order->exists ? $order->items->map(fn ($item) => ['id' => $item->id, 'image_url' => $item->image_path ? route('admin.simple-orders.items.image', [$order, $item]) : null, 'catalog_key' => $item->catalog_key, 'title' => $item->title, 'quantity' => $item->quantity, 'unit_price' => Money::number($item->unit_price_cents)])->all() : [['quantity' => 1]]);
    $items = is_array($items) ? array_values(array_filter($items, 'is_array')) : [['quantity' => 1]];
    foreach ($items as &$row) {
        $saved = $order->exists ? $order->items->firstWhere('id', $row['id'] ?? null) : null;
        $row['image_url'] = $saved?->image_path && $saved->catalog_key === ($row['catalog_key'] ?? null) ? route('admin.simple-orders.items.image', [$order, $saved]) : ($catalog[$row['catalog_key'] ?? '']['image_url'] ?? null);
    }
    unset($row);
@endphp
@section('content')
<div class="simple-accounts simple-order-page" data-simple-order-editor data-simple-catalog="{{ json_encode($catalog) }}">
    <x-ui.page-header :title="$order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد'" description="اختار الأصناف والأسعار، وراجع الفاتورة على الشمال." :back="route('admin.simple-orders.index')" />
    @if($errors->any())<div class="callout tone-danger mb-3" role="alert"><strong>راجع البيانات:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form method="post" action="{{ $order->exists ? route('admin.simple-orders.update', $order) : route('admin.simple-orders.store') }}" id="simple-order-form" enctype="multipart/form-data">
        @csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) Str::uuid()) }}">@if($order->exists)<input type="hidden" name="version" value="{{ old('version', $order->version) }}">@endif
        <div class="simple-order-layout">
            <div class="simple-order-fields">
                <x-ui.panel title="العميل والتوصيل" icon="user-round">
                    <div class="form-grid"><x-ui.input name="customer_name" label="اسم العميل" :value="$order->customer_name" maxlength="200" required autofocus /><x-ui.input name="phone" label="الهاتف" :value="$order->phone" maxlength="25" inputmode="tel" dir="ltr" required /><x-ui.input name="alternate_phone" label="هاتف آخر (اختياري)" :value="$order->alternate_phone" maxlength="25" inputmode="tel" dir="ltr" /><x-ui.input name="delivery_date" label="موعد التسليم (اختياري)" type="date" :value="$order->delivery_date?->format('Y-m-d')" /><x-ui.input name="aramex_code" label="كود أراميكس (اختياري)" :value="$order->aramex_code" maxlength="100" dir="ltr" /><x-ui.input name="address" label="العنوان (اختياري)" :value="$order->address" maxlength="3000" :span="true" /></div>
                </x-ui.panel>
                <x-ui.panel title="الأصناف" description="اختار من الستوك اليدوي، أو أضف صنفًا خاصًا بالطلب باسمه وصورته." icon="package" :flush="true">
                    <div class="simple-order-items" id="simple-order-items">@foreach($items as $index => $row)@include('admin.simple-orders.item-row', compact('index', 'row', 'catalog'))@endforeach</div>
                    <div class="simple-order-add"><button type="button" class="btn btn-outline" id="simple-add-item"><i data-lucide="plus" aria-hidden="true"></i>إضافة صنف</button><span class="field__hint">الاختيار لا يخصم من المخزون.</span></div>
                </x-ui.panel>
                <x-ui.panel title="الشحن والخصم والإضافات" icon="receipt">
                    <div class="form-grid form-grid--3 simple-order-charges"><x-ui.money-input name="shipping" label="سعر الشحن" :value="Money::number($order->shipping_cents ?? 0)" :required="false" /><x-ui.money-input name="discount" label="خصم" :value="Money::number($order->discount_cents ?? 0)" :required="false" /><x-ui.money-input name="extra" label="فلوس زيادة" :value="Money::number($order->extra_cents ?? 0)" :required="false" /></div>
                    <div class="form-grid simple-order-followup"><x-ui.select name="status" label="الحالة" :options="\App\Models\SimpleOrder::STATUSES" :value="$order->status ?? 'new'" required /><x-ui.input name="notes" label="ملاحظات (اختياري)" :value="$order->notes" maxlength="5000" placeholder="أسماء، تفاصيل التنفيذ أو التوصيل…" /></div>
                </x-ui.panel>
                <x-ui.panel title="ملفات الطلب" description="PDF اختياري · حتى 10 ملفات جديدة، كل ملف بحد أقصى 20 ميجا." icon="paperclip">
                    <div class="field"><label class="field__label" for="simple-pdfs">إرفاق ملفات PDF</label><input type="file" name="pdfs[]" id="simple-pdfs" accept="application/pdf,.pdf" multiple><small class="field__hint" data-pdf-selection>تقدر تضيف ملفات أخرى عند تعديل الطلب.</small></div>
                    @if($errors->any())<p class="field__hint">لو كنت اخترت صورًا أو ملفات قبل الحفظ، اختارها مرة أخرى.</p>@endif
                    @if($order->exists)@foreach($order->attachments as $file)<div class="simple-file-row"><a href="{{ route('admin.simple-orders.attachments.download', [$order, $file]) }}">{{ $file->file_name }}</a><label><input type="checkbox" name="remove_attachments[]" value="{{ $file->id }}" @checked(in_array($file->id, old('remove_attachments', [])))> حذف</label></div>@endforeach @endif
                </x-ui.panel>
            </div>
            <aside class="simple-order-receipt" aria-labelledby="simple-invoice-title">
                <div class="simple-receipt-heading"><i data-lucide="receipt-text" aria-hidden="true"></i><div><h2 id="simple-invoice-title">ملخص الفاتورة</h2><p>{{ $order->exists ? $order->code : 'أوردر جديد' }}</p></div></div>
                <div data-simple-invoice-items class="simple-invoice-items"></div>
                <dl class="simple-receipt-totals">@foreach(['subtotal' => 'إجمالي الأصناف', 'shipping' => 'الشحن', 'discount' => 'الخصم', 'extra' => 'الإضافات', 'total' => 'الإجمالي النهائي'] as $key => $label)<div @class(['is-total' => $key === 'total'])><dt>{{ $label }}</dt><dd data-simple-invoice="{{ $key }}">—</dd></div>@endforeach</dl>
                <p class="simple-preview-error" data-simple-order-error aria-live="polite" hidden></p>
                <button type="submit" class="btn btn-primary" id="simple-order-save"><i data-lucide="check" aria-hidden="true"></i>{{ $order->exists ? 'حفظ التعديلات' : 'حفظ الأوردر' }}</button>
            </aside>
        </div>
    </form>
    <template id="simple-order-item-template">@include('admin.simple-orders.item-row', ['index' => '__INDEX__', 'row' => ['quantity' => 1], 'catalog' => $catalog])</template>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection

@push('modals')
<x-ui.modal id="simple-item-picker" title="اختيار صنف" description="اختار من الستوك، أو سجّل صنفًا خاصًا بهذا الطلب فقط." size="lg" class="simple-accounts simple-picker">
    <div class="simple-picker-toolbar"><div class="field"><label class="sr-only" for="simple-catalog-search">ابحث عن صنف</label><input id="simple-catalog-search" type="search" placeholder="ابحث باسم الصنف…" autocomplete="off"></div><div class="simple-picker-modes"><button type="button" class="btn btn-primary" data-simple-custom>صنف خاص للطلب</button><button type="button" class="btn btn-outline" data-catalog-add>إضافة صنف للستوك</button></div></div>
    <form id="simple-catalog-create" action="{{ route('admin.simple-orders.catalog.store') }}" enctype="multipart/form-data" method="post" data-no-lock hidden>
        @csrf<input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
        <div class="form-grid"><x-ui.input name="name" label="اسم الصنف" maxlength="160" required /><x-ui.input name="unit" label="الوحدة" value="قطعة" maxlength="30" required /><div class="field span-full"><label class="field__label" for="catalog-image">صورة الصنف (اختياري)</label><input id="catalog-image" type="file" name="image" accept="image/jpeg,image/png,image/webp"><small class="field__hint">JPG أو PNG أو WebP · حتى 8 ميجا.</small></div></div>
        <p class="simple-preview-error" data-catalog-error role="alert" hidden></p><div class="simple-picker-actions"><button class="btn btn-primary" type="submit">حفظ واختيار الصنف</button><button class="btn btn-ghost" type="button" data-catalog-cancel>رجوع للأصناف</button><small>يُضاف للستوك اليدوي بكمية صفر.</small></div>
    </form>
    <div class="simple-picker-grid" data-catalog-grid></div><p data-catalog-empty hidden class="field__hint">لا توجد أصناف مطابقة. تقدر تضيف صنف جديد من هنا.</p>
</x-ui.modal>
@endpush
