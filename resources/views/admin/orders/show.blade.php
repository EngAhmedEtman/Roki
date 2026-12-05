@extends('layouts.admin')
@section('title', $order->code.' — '.$order->customer_name)
@section('content')
@php
    $activeFiles = $order->attachments->whereNull('deleted_at');
    $pdfs = $activeFiles->where('kind', 'pdf');
    $images = $activeFiles->where('kind', 'image');
    $statusTones = ['new' => 'info', 'preparing' => 'warning', 'approval' => 'violet', 'production' => 'warning', 'ready' => 'primary', 'shipped' => 'info', 'delivered' => 'success', 'completed' => 'success', 'cancelled' => 'danger'];
@endphp
<x-ui.page-header :title="$order->code.' — '.$order->customer_name" :description="'اتسجل '.$order->created_at->timezone('Africa/Cairo')->format('d/m/Y h:i A')" :back="route('admin.orders.index')" :crumbs="['الطلبات' => route('admin.orders.index'), $order->code => null]">
    <x-ui.badge :tone="$statusTones[$order->status] ?? 'neutral'">{{ \App\Models\CustomerOrder::STATUSES[$order->status] }}</x-ui.badge>
    <x-ui.badge :tone="$order->balance_cents > 0 ? 'warning' : 'success'">{{ \App\Models\CustomerOrder::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status }}</x-ui.badge>
    @can('orders.edit')<a href="{{ route('admin.orders.edit', $order) }}" class="btn btn-primary"><i data-lucide="pencil"></i>تعديل الطلب</a>@endcan
</x-ui.page-header>
<div class="grid grid-sidebar">
<div class="orders-page orders-compact" style="max-width:none; margin:0">
    <section class="orders-panel"><h2>العميل والتوصيل</h2><dl class="order-details order-customer-details">
        <div><dt>العميل</dt><dd>{{ $order->customer_name }}</dd></div><div><dt>التليفون</dt><dd><a href="{{ $order->whatsapp_url }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $order->phone }}</a></dd></div><div><dt>رقم آخر</dt><dd dir="ltr">{{ $order->alternate_phone ?: '—' }}</dd></div><div><dt>أراميكس</dt><dd>{{ $order->aramex_code ?: 'لم يُحدد' }}</dd></div><div class="span-2"><dt>العنوان</dt><dd class="preserve-lines">{{ $order->address }}</dd></div><div><dt>التسليم</dt><dd>{{ $order->delivery_date?->format('d/m/Y') ?? 'لم يُحدد' }}</dd></div>
    </dl></section>
    <section class="orders-panel"><h2>تفاصيل الطلب</h2><div class="orders-table-wrap"><table class="orders-table"><thead><tr><th scope="col">البند</th><th scope="col">الكمية</th><th scope="col">سعر القطعة</th><th scope="col">الإجمالي</th></tr></thead><tbody>
        @foreach($order->items as $item)
            @php $image = $images->firstWhere('customer_order_item_id', $item->id); @endphp
            <tr><th scope="row"><div class="order-design-cell">@if($image)<a href="{{ route('admin.orders.files.preview', [$order, $image]) }}" target="_blank" rel="noopener noreferrer"><img src="{{ route('admin.orders.files.preview', [$order, $image]) }}" alt="{{ $item->title }}" loading="lazy" width="48" height="60"></a>@endif<div>{{ $item->title }}@if($item->notes)<small class="preserve-lines">{{ $item->notes }}</small>@endif</div></div></th><td>{{ $item->quantity }} {{ $item->unit_label }}</td><td>{{ \App\Models\CustomerOrder::money($item->unit_price_cents) }}</td><td>{{ \App\Models\CustomerOrder::money($item->total_cents) }}</td></tr>
        @endforeach
    </tbody></table></div></section>
    <section class="orders-panel" id="print-files"><div class="orders-section-heading"><div><h2>ملفات PDF للطباعة <span class="order-count">{{ $pdfs->count() }}</span></h2><p>ملفات الطلب كاملة، جاهزة للتنزيل بنفس الأصل.</p></div>@can('orders.edit')<a class="orders-button" href="{{ route('admin.orders.edit', $order) }}#order-pdfs">+ إرفاق PDF</a>@endcan</div>
        <div class="order-print-files">@forelse($pdfs as $file)<article class="order-print-file">
            <label class="order-select-pdf"><input type="checkbox" name="files[]" value="{{ $file->id }}" form="order-print-share" checked aria-label="مشاركة {{ $file->name }}"><span class="order-file-type">PDF</span></label>
            <div class="order-pdf-name">{{ $file->name }}<small>{{ number_format($file->size / 1024, 1) }} KB · {{ $file->is_public ? 'رابط عام مفعّل' : 'خاص بالداشبورد' }}</small></div>
            @include('admin.orders.file-actions')
        </article>@empty<p class="orders-help">لسه مفيش ملفات طباعة. أرفق ملفات الطلب من تعديل الطلب.</p>@endforelse</div>
        @if($pdfs->isNotEmpty())<details class="order-print-share"><summary>مشاركة الملفات المحددة مع المطبعة على واتساب</summary>
            <form id="order-print-share" method="POST" action="{{ route('admin.orders.print-share', $order) }}" target="_blank" rel="noopener noreferrer">@csrf
                <label>رقم واتساب المطبعة<input name="printer_phone" value="{{ old('printer_phone') }}" inputmode="tel" dir="ltr" placeholder="01xxxxxxxxx أو +20..." required></label>
                <button type="submit" class="orders-button primary">تفعيل الروابط وفتح واتساب</button>
                <p>هتتفعل روابط عامة لملفات PDF المحددة، وتفتح رسالة تراجعها قبل الإرسال. تقدر توقف الروابط من «إدارة الملف».</p>
            </form>
        </details>@endif
        <p id="order-copy-status" role="status" aria-live="polite"></p>
    </section>
    <section class="orders-panel order-summary-panel"><h2>ملخص طلب العميل</h2><div class="orders-financial-grid">
        <div><p class="order-summary-quantity">{{ $order->items_summary }}</p>@if($order->notes)<p class="preserve-lines">{{ $order->notes }}</p>@endif@can('orders.edit')<a class="orders-button" href="{{ route('admin.orders.edit', $order) }}#order-live-summary">تعديل الخصم والشحن والعربون</a>@endcan</div>
        <aside class="order-receipt"><dl>@foreach(['subtotal_cents' => 'قيمة البنود', 'discount_cents' => 'الخصم', 'shipping_cents' => 'الشحن', 'total_cents' => 'الإجمالي', 'paid_cents' => 'العربون / المدفوع', 'balance_cents' => 'الباقي المراد تحصيله'] as $key => $label)<div @class(['receipt-balance' => $key === 'balance_cents', 'receipt-total' => $key === 'total_cents'])><dt>{{ $label }}</dt><dd>{{ \App\Models\CustomerOrder::money($order->{$key}) }}</dd></div>@endforeach</dl></aside>
    </div></section>
    @if($images->isNotEmpty())<section class="orders-panel"><details class="order-image-history"><summary>صور البنود وروابطها <span class="order-count">{{ $images->count() }}</span></summary><div class="order-image-files">@foreach($images as $file)<article class="order-print-file"><a href="{{ route('admin.orders.files.preview', [$order, $file]) }}" target="_blank" rel="noopener noreferrer"><img class="order-file-thumb" src="{{ route('admin.orders.files.preview', [$order, $file]) }}" alt="{{ $file->name }}" loading="lazy"></a><div class="order-pdf-name">{{ $file->name }}<small>{{ $order->items->firstWhere('id', $file->customer_order_item_id)?->title ?? 'صورة محفوظة من تعديل سابق' }}</small></div>@include('admin.orders.file-actions')</article>@endforeach</div></details></section>@endif
    @if($order->attachments->whereNotNull('deleted_at')->isNotEmpty())<section class="orders-panel"><details class="order-history"><summary>ملفات مؤرشفة — يمكن استرجاعها</summary>@foreach($order->attachments->whereNotNull('deleted_at') as $file)<div class="orders-section-heading"><span>{{ $file->name }}</span><form method="POST" action="{{ route('admin.orders.files.restore', [$order, $file->id]) }}">@csrf<button class="orders-button">استرجاع الملف</button></form></div>@endforeach</details></section>@endif
    <section class="orders-panel"><h2>سجل التعديلات</h2>@foreach($order->revisions as $revision)<details class="order-history"><summary>نسخة {{ $revision->version }} · {{ $revision->action }} · {{ $revision->created_at->timezone('Africa/Cairo')->format('d/m/Y h:i A') }} · {{ $revision->user?->name ?? 'مستخدم سابق' }}</summary><div class="order-history-data"><p>{{ $revision->snapshot['customer_name'] }} · <bdi>{{ $revision->snapshot['phone'] }}</bdi> · <bdi>{{ $revision->snapshot['alternate_phone'] ?? '' }}</bdi></p><p class="preserve-lines">{{ $revision->snapshot['address'] }}</p><p>أراميكس: {{ $revision->snapshot['aramex_code'] ?: '—' }} · الحالة: {{ \App\Models\CustomerOrder::STATUSES[$revision->snapshot['status']] }} · التسليم: {{ $revision->snapshot['delivery_date'] ?? '—' }}</p>@foreach($revision->snapshot['items'] as $item)<p>{{ $item['title'] }} — {{ $item['quantity'] }} × {{ \App\Models\CustomerOrder::money((int) $item['unit_price_cents']) }} @if($item['notes']) · {{ $item['notes'] }} @endif</p>@endforeach<p>الإجمالي: {{ \App\Models\CustomerOrder::money((int) $revision->snapshot['total_cents']) }} · المدفوع: {{ \App\Models\CustomerOrder::money((int) $revision->snapshot['paid_cents']) }} · خصم: {{ \App\Models\CustomerOrder::money((int) $revision->snapshot['discount_cents']) }} · شحن: {{ \App\Models\CustomerOrder::money((int) $revision->snapshot['shipping_cents']) }}</p><p class="preserve-lines">{{ $revision->snapshot['notes'] }}</p></div></details>@endforeach</section>
    @can('orders.archive')<form method="POST" action="{{ route('admin.orders.destroy', $order) }}" class="order-archive-form" data-confirm="أرشفة الطلب؟ تقدر تسترجعه بعدين.">@csrf @method('DELETE')<button type="submit" class="btn btn-ghost btn-sm text-danger"><i data-lucide="archive"></i>أرشفة الطلب</button></form>@endcan
</div>
<div class="stack">
@include('admin.orders.finance')
</div>
</div>
@endsection
@push('scripts')@vite('resources/js/orders.js')@endpush
