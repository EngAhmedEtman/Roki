@extends('layouts.admin')
@section('title', $order->code)
@section('content')
<div class="simple-accounts simple-order-page" data-simple-order-view>
    <x-ui.page-header :title="$order->code.' · '.$order->customer_name" :description="\App\Models\SimpleOrder::STATUSES[$order->status]" :back="route('admin.simple-orders.index')"><button type="button" class="btn btn-outline" data-simple-order-print><i data-lucide="printer" aria-hidden="true"></i>طباعة الفاتورة</button><a class="btn btn-primary" href="{{ route('admin.simple-orders.edit', $order) }}"><i data-lucide="pencil" aria-hidden="true"></i>تعديل الأوردر</a><a class="btn btn-outline" href="{{ route('admin.simple-orders.create') }}">أوردر جديد</a></x-ui.page-header>
    <div class="simple-order-layout">
        <div class="simple-order-fields">
            <x-ui.panel title="بيانات العميل" icon="user-round"><dl class="simple-order-customer"><div><dt>العميل</dt><dd>{{ $order->customer_name }}</dd></div><div><dt>الهاتف</dt><dd><bdi>{{ $order->phone }}</bdi>@if($order->alternate_phone) · <bdi>{{ $order->alternate_phone }}</bdi>@endif</dd></div><div><dt>العنوان</dt><dd>{{ $order->address ?: '—' }}</dd></div><div><dt>موعد التسليم</dt><dd>{{ $order->delivery_date?->format('Y/m/d') ?? '—' }}</dd></div>@if($order->notes)<div class="span-full"><dt>ملاحظات</dt><dd>{{ $order->notes }}</dd></div>@endif</dl></x-ui.panel>
            <x-ui.panel title="الأصناف" icon="package" :flush="true"><x-ui.table><thead><tr><th>الصنف</th><th class="num">الكمية</th><th class="num">سعر الوحدة</th><th class="num">الإجمالي</th></tr></thead><tbody>@foreach($order->items as $item)<tr><td data-label="الصنف">{{ $item->title }}</td><td data-label="الكمية" class="num">{{ $item->quantity }}</td><td data-label="سعر الوحدة" class="num"><x-ui.money :cents="$item->unit_price_cents" /></td><td data-label="الإجمالي" class="num"><x-ui.money :cents="$item->total_cents" /></td></tr>@endforeach</tbody></x-ui.table></x-ui.panel>
        </div>
        <aside class="simple-order-receipt"><div class="simple-receipt-heading"><i data-lucide="receipt-text" aria-hidden="true"></i><div><h2>الفاتورة</h2><p><bdi>{{ $order->code }}</bdi> · {{ $order->created_at->timezone('Africa/Cairo')->format('Y/m/d') }}</p></div></div><dl class="simple-receipt-totals">@foreach(['subtotal' => 'إجمالي الأصناف', 'shipping' => 'الشحن', 'discount' => 'الخصم', 'extra' => 'الإضافات', 'total' => 'الإجمالي النهائي'] as $key => $label)<div @class(['is-total' => $key === 'total'])><dt>{{ $label }}</dt><dd><x-ui.money :cents="$key === 'discount' ? -$order->discount_cents : $order->{$key.'_cents'}" /></dd></div>@endforeach</dl></aside>
    </div>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
