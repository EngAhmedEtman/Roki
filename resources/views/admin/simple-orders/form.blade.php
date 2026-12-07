@extends('layouts.admin')
@section('title', $order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد')
@php
    use App\Support\Money;
    use Illuminate\Support\Str;
    $items = old('items', $order->exists ? $order->items->map(fn ($item) => ['catalog_key' => $item->catalog_key, 'title' => $item->title, 'quantity' => $item->quantity, 'unit_price' => Money::number($item->unit_price_cents)])->all() : [['quantity' => 1]]);
@endphp
@section('content')
<div class="simple-accounts simple-order-page" data-simple-order-editor data-simple-catalog="{{ json_encode($catalog) }}">
    <x-ui.page-header :title="$order->exists ? 'تعديل '.$order->code : 'أوردر بسيط جديد'" description="اختار الأصناف والأسعار، وراجع الفاتورة على الشمال." :back="route('admin.simple-orders.index')" />
    @if($errors->any())<div class="callout tone-danger mb-3" role="alert"><strong>راجع البيانات:</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form method="post" action="{{ $order->exists ? route('admin.simple-orders.update', $order) : route('admin.simple-orders.store') }}" id="simple-order-form">
        @csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) Str::uuid()) }}">@if($order->exists)<input type="hidden" name="version" value="{{ old('version', $order->version) }}">@endif
        <div class="simple-order-layout">
            <div class="simple-order-fields">
                <x-ui.panel title="العميل والتوصيل" icon="user-round">
                    <div class="form-grid"><x-ui.input name="customer_name" label="اسم العميل" :value="$order->customer_name" maxlength="200" required autofocus /><x-ui.input name="phone" label="الهاتف" :value="$order->phone" maxlength="25" inputmode="tel" dir="ltr" required /><x-ui.input name="alternate_phone" label="هاتف آخر (اختياري)" :value="$order->alternate_phone" maxlength="25" inputmode="tel" dir="ltr" /><x-ui.input name="delivery_date" label="موعد التسليم (اختياري)" type="date" :value="$order->delivery_date?->format('Y-m-d')" /><x-ui.input name="address" label="العنوان (اختياري)" :value="$order->address" maxlength="3000" :span="true" /></div>
                </x-ui.panel>
                <x-ui.panel title="الأصناف" description="اختار صنفًا مسجلًا أو اكتب صنفًا يدويًا، وحدّد الكمية وسعر الوحدة." icon="package" :flush="true">
                    <div class="simple-order-items" id="simple-order-items">@foreach($items as $index => $row)@include('admin.simple-orders.item-row', compact('index', 'row', 'catalog'))@endforeach</div>
                    <div class="simple-order-add"><button type="button" class="btn btn-outline" id="simple-add-item"><i data-lucide="plus" aria-hidden="true"></i>إضافة صنف</button><span class="field__hint">الاختيار لا يخصم من المخزون.</span></div>
                </x-ui.panel>
                <x-ui.panel title="الشحن والخصم والإضافات" icon="receipt">
                    <div class="form-grid form-grid--3 simple-order-charges"><x-ui.money-input name="shipping" label="سعر الشحن" :value="Money::number($order->shipping_cents ?? 0)" :required="false" /><x-ui.money-input name="discount" label="خصم" :value="Money::number($order->discount_cents ?? 0)" :required="false" /><x-ui.money-input name="extra" label="فلوس زيادة" :value="Money::number($order->extra_cents ?? 0)" :required="false" /></div>
                    <div class="form-grid simple-order-followup"><x-ui.select name="status" label="الحالة" :options="\App\Models\SimpleOrder::STATUSES" :value="$order->status ?? 'new'" required /><x-ui.input name="notes" label="ملاحظات (اختياري)" :value="$order->notes" maxlength="5000" placeholder="أسماء، تفاصيل التنفيذ أو التوصيل…" /></div>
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
