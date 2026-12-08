@extends('layouts.admin')
@section('title', $order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد')
@php
    use App\Support\Money;
    use Illuminate\Support\Str;
    $items = old('items', $order->exists ? $order->items->map(fn ($item) => ['id' => $item->id, 'image_url' => $item->image_path ? route('admin.simple-orders.items.image', [$order, $item]) : null, 'catalog_key' => $item->catalog_key, 'title' => $item->title, 'quantity' => $item->quantity, 'unit_price' => Money::number($item->unit_price_cents)])->all() : []);
    $items = is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    foreach ($items as &$row) {
        $saved = $order->exists ? $order->items->firstWhere('id', $row['id'] ?? null) : null;
        $row['image_url'] = $saved?->image_path && $saved->catalog_key === ($row['catalog_key'] ?? null) ? route('admin.simple-orders.items.image', [$order, $saved]) : null;
    }
    unset($row);
    $deliveryOpen = filled(old('delivery_date', $order->delivery_date)) || $errors->has('delivery_date');
    $filesOpen = filled(old('notes', $order->notes)) || ($order->exists && $order->attachments->isNotEmpty()) || $errors->has('pdfs') || collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'pdfs.'));

@endphp
@section('content')
<div class="simple-accounts simple-order-page simple-order-editor" data-simple-order-editor data-simple-catalog="{{ json_encode($catalog) }}">
    <x-ui.page-header :title="$order->exists ? 'تعديل '.$order->code : 'أوردر جديد'" description="بيانات العميل، الأصناف، والفاتورة." :back="route('admin.simple-orders.index')" />
    @if($errors->any())<div class="callout tone-danger mb-3" role="alert"><strong>راجع البيانات:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach<p>لو اخترت صورًا أو ملفات، اختارها مرة أخرى.</p></div>@endif
    <form method="post" action="{{ $order->exists ? route('admin.simple-orders.update', $order) : route('admin.simple-orders.store') }}" id="simple-order-form" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) Str::uuid()) }}">
        @if($order->exists)<input type="hidden" name="version" value="{{ old('version', $order->version) }}">@endif
        <div class="simple-order-layout">
            <div class="simple-order-fields">
                <x-ui.panel title="العميل والتوصيل" icon="user-round">
                    <div class="form-grid simple-customer-fields">
                        <x-ui.input name="customer_name" label="اسم العميل" :value="$order->customer_name" maxlength="200" required autofocus />
                        <x-ui.input name="phone" label="رقم الهاتف" :value="$order->phone" maxlength="25" inputmode="tel" dir="ltr" required />
                        <x-ui.input name="alternate_phone" label="رقم آخر" :value="$order->alternate_phone" maxlength="25" inputmode="tel" dir="ltr" />
                        <x-ui.input name="aramex_code" label="كود أراميكس (اختياري)" :value="$order->aramex_code" maxlength="100" dir="ltr" />
                        <x-ui.input name="address" label="العنوان" :value="$order->address" maxlength="3000" :span="true" placeholder="العنوان بالتفصيل (اختياري)" />
                    </div>
                    <details class="simple-order-options" @if($deliveryOpen) open @endif>
                        <summary>موعد التسليم <span>{{ old('delivery_date', $order->delivery_date?->format('Y-m-d')) ?: 'اختياري' }}</span></summary>
                        <div class="simple-delivery-field"><x-ui.input name="delivery_date" label="تاريخ التسليم" type="date" :value="$order->delivery_date?->format('Y-m-d')" /></div>
                    </details>
                </x-ui.panel>
                <x-ui.panel title="أصناف الطلب" icon="package" :flush="true">
                    <div class="simple-line-add-bar">
                        <button type="button" class="btn btn-soft" data-add-line="card"><i data-lucide="plus" aria-hidden="true"></i>كارت</button>
                        <button type="button" class="btn btn-soft" data-add-line="sticker"><i data-lucide="plus" aria-hidden="true"></i>استيكر</button>
                        <button type="button" class="btn btn-outline" data-add-line="stock"><i data-lucide="package" aria-hidden="true"></i>صنف جاهز</button>
                    </div>
                    <div class="simple-order-items" id="simple-order-items">@foreach($items as $index => $row)@include('admin.simple-orders.item-row', compact('index', 'row', 'catalog'))@endforeach</div>
                    <div class="simple-lines-empty" data-simple-empty @if(count($items)) hidden @endif><i data-lucide="package-plus" aria-hidden="true"></i><span>ابدأ بإضافة كارت، استيكر أو صنف جاهز.</span></div>
                </x-ui.panel>
                <x-ui.panel title="الشحن والإضافات" icon="receipt">
                    <div class="form-grid form-grid--3 simple-order-charges">
                        <x-ui.money-input name="shipping" label="الشحن" :value="Money::number($order->shipping_cents ?? 0)" :required="false" />
                        <x-ui.money-input name="discount" label="خصم" :value="Money::number($order->discount_cents ?? 0)" :required="false" />
                        <x-ui.money-input name="extra" label="مبلغ إضافي" :value="Money::number($order->extra_cents ?? 0)" :required="false" />
                    </div>
                    <div class="simple-order-deposit"><x-ui.money-input name="deposit" label="العربون" :value="Money::number($order->deposit_cents ?? 0)" :required="false" /><p class="field__hint">يُخصم من المبلغ المتبقي على العميل.</p></div>
                    <details class="simple-order-options" @if($filesOpen) open @endif>
                        <summary>ملاحظات وملفات PDF @if($order->exists && $order->attachments->isNotEmpty())<span>{{ $order->attachments->count() }} ملفات محفوظة</span>@endif</summary>
                        <div class="form-grid">
                            <x-ui.input name="notes" label="ملاحظات" :value="$order->notes" maxlength="5000" :span="true" placeholder="أي تفاصيل تخص الطلب…" />
                            <div class="field span-full"><label class="field__label" for="simple-pdfs">ملفات PDF</label><input type="file" name="pdfs[]" id="simple-pdfs" accept="application/pdf,.pdf" multiple><small class="field__hint" data-pdf-selection>اختياري · حتى 10 ملفات، كل ملف حتى 20 ميجا.</small></div>
                        </div>
                        @if($order->exists)@foreach($order->attachments as $file)<div class="simple-file-row"><a href="{{ route('admin.simple-orders.attachments.download', [$order, $file]) }}">{{ $file->file_name }}</a><label><input type="checkbox" name="remove_attachments[]" value="{{ $file->id }}" @checked(in_array($file->id, old('remove_attachments', [])))> حذف</label></div>@endforeach @endif
                    </details>
                </x-ui.panel>
            </div>
            <aside class="simple-order-receipt" aria-labelledby="simple-invoice-title">
                <div class="simple-receipt-heading"><i data-lucide="receipt-text" aria-hidden="true"></i><div><h2 id="simple-invoice-title">ملخص الفاتورة</h2><p>{{ $order->exists ? $order->code : 'أوردر جديد' }}</p></div></div>
                <div data-simple-invoice-items class="simple-invoice-items"></div>
                <dl class="simple-receipt-totals">@foreach(['subtotal' => 'إجمالي الأصناف', 'shipping' => 'الشحن', 'discount' => 'الخصم', 'extra' => 'الإضافات', 'total' => 'إجمالي الطلب', 'deposit' => 'العربون', 'remaining' => 'المتبقي بعد العربون'] as $key => $label)<div @class(['is-total' => $key === 'remaining'])><dt>{{ $label }}</dt><dd data-simple-invoice="{{ $key }}">—</dd></div>@endforeach</dl>
                <p class="simple-preview-error" data-simple-order-error aria-live="polite" hidden></p>
                <button type="submit" class="btn btn-primary" id="simple-order-save"><i data-lucide="check" aria-hidden="true"></i>{{ $order->exists ? 'حفظ التعديلات' : 'حفظ الأوردر' }}</button>
            </aside>
        </div>
    </form>
    <template id="simple-order-item-template">@include('admin.simple-orders.item-row', ['index' => '__INDEX__', 'row' => [], 'catalog' => $catalog])</template>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
@push('modals')
@include('admin.simple-orders.line-editor')
@endpush
