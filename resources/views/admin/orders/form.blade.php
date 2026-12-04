@extends('layouts.admin')
@section('title', $order->exists ? 'تعديل '.$order->code : 'طلب جديد')
@section('breadcrumbs')<a href="{{ route('admin.orders.index') }}">الطلبات</a><span> / {{ $order->exists ? $order->code : 'طلب جديد' }}</span>@endsection
@section('content')
@php
    $rows = old('items', $order->exists ? $order->items->map(fn ($item) => ['id' => $item->id, 'kind' => $item->kind, 'product_id' => $item->product_id, 'design_id' => $item->design_id, 'title' => $item->title, 'quantity' => $item->quantity, 'unit_price' => \App\Support\Money::number($item->unit_price_cents), 'unit_cost' => $item->unit_cost_cents !== null ? \App\Support\Money::number($item->unit_cost_cents) : '', 'notes' => $item->notes])->all() : [['quantity' => 50]]);
    $products = \App\Models\Product::where('is_active', true)->orderBy('name')->get();
    $pdfs = $order->attachments->where('kind', 'pdf');
@endphp
<div class="orders-page orders-compact">
    <header class="orders-heading"><div><h1>{{ $order->exists ? $order->code.' — '.$order->customer_name : 'طلب جديد' }}</h1><p>{{ $order->exists ? $order->created_at->timezone('Africa/Cairo')->format('d/m/Y h:i A') : 'التاريخ ورقم الطلب بيتسجلوا تلقائيًا' }}</p></div><a class="orders-button" href="{{ $order->exists ? route('admin.orders.show', $order) : route('admin.orders.index') }}">رجوع</a></header>
    @if($errors->any())<div class="orders-errors" role="alert"><strong>راجع البيانات:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul><p>أعد اختيار الملفات الجديدة قبل الحفظ.</p></div>@endif
    <form id="customer-order-form" @can('orders.edit_costs') data-costs="1" @endcan method="POST" enctype="multipart/form-data" action="{{ $order->exists ? route('admin.orders.update', $order) : route('admin.orders.store') }}">
        @csrf <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',(string) \Illuminate\Support\Str::uuid()) }}"> @if($order->exists)@method('PUT')<input type="hidden" name="version" value="{{ old('version', $order->version) }}">@endif
        <section class="orders-panel"><h2>العميل والتوصيل</h2><div class="orders-fields order-customer-fields">
            <label>اسم العميل<input name="customer_name" value="{{ old('customer_name', $order->customer_name) }}" maxlength="200" required autocomplete="name"></label>
            <label>رقم التليفون<input name="phone" value="{{ old('phone', $order->phone) }}" inputmode="tel" dir="ltr" required autocomplete="tel"></label>
            <label>رقم آخر — اختياري<input name="alternate_phone" value="{{ old('alternate_phone', $order->alternate_phone) }}" inputmode="tel" dir="ltr"></label>
            <label>كود أراميكس — اختياري<input name="aramex_code" value="{{ old('aramex_code', $order->aramex_code) }}" maxlength="100" dir="ltr"></label>
            <label class="span-2">العنوان التفصيلي<textarea name="address" rows="2" maxlength="3000" required placeholder="المحافظة، المنطقة، الشارع، العقار والشقة">{{ old('address', $order->address) }}</textarea></label>
        </div></section>
        <section class="orders-panel order-designs-panel"><div class="orders-section-heading"><div><h2>تفاصيل الطلب</h2><p>كروت واستيكرات للطباعة، أو منتجات (شوكولاتة، تغليف…). حدد كمية وسعر كل بند.</p></div></div>
            <div id="order-item-list">@foreach($rows as $index => $row)@include('admin.orders.item-row', compact('index', 'row'))@endforeach</div>
            <div class="order-add-buttons"><button class="orders-button order-add-design" type="button" id="add-order-item" data-add-order-kind="design">+ كارت / استيكر</button><button class="orders-button order-add-design" type="button" id="add-order-product" data-add-order-kind="product">+ إضافة منتج آخر</button></div>
            <datalist id="order-product-names"><option value="شوكولاتة"><option value="فيونكة"><option value="سبحة"><option value="استيكر"><option value="تغليف"></datalist>
        </section>
        <section class="orders-panel"><div class="orders-section-heading"><div><h2>ملفات PDF للطباعة</h2><p>ملفات الطلب كاملة، مستقلة عن صور التصاميم.</p></div><label class="orders-button order-upload-pdfs">+ إرفاق ملفات PDF<input id="order-pdfs" name="pdfs[]" type="file" accept="application/pdf,.pdf" multiple></label></div>
            <ul id="order-new-pdfs" class="order-pdf-list" aria-live="polite"></ul>
            @if($pdfs->isNotEmpty())<ul class="order-pdf-list">@foreach($pdfs as $pdf)<li><span class="order-file-type">PDF</span><span class="order-pdf-name">{{ $pdf->name }}<small>محفوظ · {{ number_format($pdf->size / 1024, 1) }} KB</small></span><a class="orders-button" href="{{ route('admin.orders.files.download', [$order, $pdf]) }}">تنزيل الأصل</a></li>@endforeach</ul><p class="orders-help">المشاركة مع المطبعة وإدارة الملفات من <a href="{{ route('admin.orders.show', $order) }}#print-files">تفاصيل الطلب</a>.</p>@endif
            <p class="orders-help">اختار أكثر من PDF معًا. حتى 10 ملفات جديدة في الحفظة، و25 MB للملف. الأصول بتتحفظ كما هي.</p>
        </section>
        @include('admin.orders.operations-form')
        <section class="orders-panel"><h2>حالة الطلب والملاحظات</h2><div class="orders-fields order-followup-fields">
            <label>الحالة<select name="status" required>@foreach(collect(\App\Models\CustomerOrder::STATUSES)->except(array_diff(['completed','cancelled'], [$order->status]))->all() as $value => $label)<option value="{{ $value }}" @selected(old('status', $order->status) === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>ميعاد التسليم<input type="date" name="delivery_date" value="{{ old('delivery_date', $order->delivery_date?->format('Y-m-d')) }}"></label>
            <label class="span-2">ملاحظات الطلب<textarea name="notes" maxlength="10000" rows="2" placeholder="الأسماء، التاريخ، التغليف أو تعليمات الشحن...">{{ old('notes', $order->notes) }}</textarea></label>
        </div></section>
        <section class="orders-panel order-summary-panel"><h2>ملخص طلب العميل</h2><div id="order-live-summary" class="order-live-summary" aria-live="polite"></div>
            <div class="orders-financial-grid"><div class="orders-fields order-money-fields">
                <label>الخصم<input type="text" data-money name="discount" value="{{ old('discount', \App\Support\Money::number($order->discount_cents ?? 0)) }}" min="0" step="0.01" required inputmode="decimal"></label>
                <label>الشحن على العميل<input type="text" data-money name="shipping" value="{{ old('shipping', \App\Support\Money::number($order->shipping_cents ?? 0)) }}" min="0" step="0.01" required list="order-shipping-rates" inputmode="decimal"><datalist id="order-shipping-rates">@foreach($pricing['shippingRates'] as $rate)<option value="{{ $rate['cents'] / 100 }}">{{ $rate['label'] }}</option>@endforeach</datalist></label>
                <label>العربون / إجمالي المدفوع<input @readonly($order->exists) type="text" data-money name="paid" value="{{ old('paid', \App\Support\Money::number($order->paid_cents ?? 0)) }}" min="0" step="0.01" required inputmode="decimal"></label>
                @can('orders.edit_costs')
                    @php $shippingPayment = $order->exists ? app(\App\Services\Orders\OrderFinanceService::class)->courierCost($order) : null; @endphp
                    <label>شركة الشحن هتاخد مني<input type="text" data-money name="actual_shipping" value="{{ old('actual_shipping', $shippingPayment ? \App\Support\Money::number($shippingPayment->amount_cents) : '') }}" inputmode="decimal" dir="ltr" placeholder="اكتبه لما تعرفه"></label>
                    <div class="order-shipping-account"><x-ui.account-select name="shipping_account_id" label="الشحن مدفوع من" :value="old('shipping_account_id', $shippingPayment?->from_account_id)" placeholder="اختر الحساب" /></div>
                @endcan
            </div><aside class="order-receipt" aria-label="ملخص الحساب"><dl>@foreach(['subtotal' => 'قيمة البنود', 'discount' => 'الخصم', 'shipping' => 'الشحن على العميل', 'total' => 'هتاخد من العميل إجمالي', 'paid' => 'العربون / المدفوع', 'balance' => 'الباقي المراد تحصيله'] as $key => $label)<div @class(['receipt-total' => $key === 'total', 'receipt-balance' => $key === 'balance'])><dt>{{ $label }}</dt><dd id="order-{{ $key }}">—</dd></div>@endforeach</dl><p id="order-money-error" class="orders-inline-error" role="status"></p></aside></div>
            @can('orders.edit_costs')
                <div class="order-profit-preview" aria-live="polite">
                    <h3>ربحك من الأوردر ده <small>(ليك بس — العميل مابيشوفهوش)</small></h3>
                    <dl id="order-profit-preview"></dl>
                    <p class="orders-help">التكلفة هي اللي إنت كاتبها في كل بند — مش مربوطة بصفحة المنتجات. ده ربح الأوردر قبل مصروفاتك العامة والرواتب.</p>
                </div>
            @endcan
        </section>
        <div class="orders-save-bar"><strong id="order-save-total">—</strong><button class="orders-button primary" type="submit" id="save-customer-order">{{ $order->exists ? 'حفظ التعديلات' : 'حفظ الطلب' }}</button></div>
    </form>
    <template id="order-item-template">@include('admin.orders.item-row', ['index' => '__INDEX__', 'row' => ['kind' => 'design', 'quantity' => 50]])</template>
    <template id="order-product-template">@include('admin.orders.item-row', ['index' => '__INDEX__', 'row' => ['kind' => 'product', 'quantity' => 1]])</template>
</div>
@endsection
@push('scripts')@vite('resources/js/orders.js')@endpush
