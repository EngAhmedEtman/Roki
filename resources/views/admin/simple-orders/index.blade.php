@extends('layouts.admin')
@section('title', 'الأوردرات البسيطة')
@section('content')
<div class="simple-accounts simple-order-page">
    <x-ui.page-header title="الأوردرات البسيطة" description="بيانات العميل، الأصناف، والإجمالي — من غير حسابات أو تحريك مخزون."><a class="btn btn-primary" href="{{ route('admin.simple-orders.create') }}"><i data-lucide="plus" aria-hidden="true"></i>أوردر جديد</a></x-ui.page-header>
    @if($errors->has('status') || $errors->has('version'))<div class="callout tone-danger mb-3" role="alert">{{ $errors->first('status') ?: $errors->first('version') }}</div>@endif
    <x-ui.panel title="الأوردرات المسجلة" icon="clipboard-list" :flush="true">
        <form method="get" action="{{ route('admin.simple-orders.index') }}" class="simple-history-filters"><x-ui.input name="q" label="بحث" :value="$filters['q'] ?? ''" placeholder="رقم الأوردر، العميل، الهاتف أو أراميكس…" /><div class="field"><label class="field__label" for="simple-status-filter">الحالة</label><select name="status" id="simple-status-filter"><option value="">كل الحالات</option>@foreach(\App\Models\SimpleOrder::STATUSES as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div><button type="submit" class="btn btn-outline">بحث</button>@if(array_filter($filters))<a class="btn btn-ghost" href="{{ route('admin.simple-orders.index') }}">مسح الفلتر</a>@endif</form>
        @if($rows->isEmpty())<x-ui.empty icon="clipboard-pen" title="لا توجد أوردرات هنا بعد" text="سجّل أول أوردر بالبيانات والأسعار اللي تختارها."><a class="btn btn-primary" href="{{ route('admin.simple-orders.create') }}">أوردر جديد</a></x-ui.empty>@else
        <div class="simple-order-cards">
            @foreach($rows as $order)<article class="simple-order-card">
                <header><a class="cell-title" href="{{ route('admin.simple-orders.show', $order) }}"><bdi>{{ $order->code }}</bdi> · {{ $order->customer_name }}</a></header>
                @include('admin.simple-orders.status-form', ['order' => $order])
                <div class="simple-order-card-images">@foreach($order->items->take(4) as $item)<div class="simple-order-card-product">@if($item->image_path)<a href="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" target="_blank" rel="noopener"><img src="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" alt="{{ $item->title }}" loading="lazy"></a>@else<div class="simple-image-placeholder" aria-hidden="true"><i data-lucide="package"></i></div>@endif<div><strong>{{ $item->title }}</strong><small>{{ $item->quantity }} × <x-ui.money :cents="$item->unit_price_cents" /></small></div></div>@endforeach</div>
                @if($order->items->count() > 4)<a class="simple-card-more" href="{{ route('admin.simple-orders.show', $order) }}">+ {{ $order->items->count() - 4 }} أصناف أخرى</a>@endif
                <dl class="simple-card-summary"><div><dt>الهاتف</dt><dd><bdi>{{ $order->phone }}</bdi>@if($order->alternate_phone)<br><bdi>{{ $order->alternate_phone }}</bdi>@endif</dd></div><div><dt>التسليم</dt><dd>{{ $order->delivery_date?->format('Y/m/d') ?? '—' }}</dd></div><div><dt>كود أراميكس</dt><dd><bdi>{{ $order->aramex_code ?: '—' }}</bdi></dd></div><div><dt>تاريخ الطلب</dt><dd>{{ $order->created_at->timezone('Africa/Cairo')->format('Y/m/d') }}</dd></div>@if($order->address)<div class="span-full"><dt>العنوان</dt><dd>{{ $order->address }}</dd></div>@endif @if($order->notes)<div class="span-full"><dt>ملاحظات</dt><dd>{{ $order->notes }}</dd></div>@endif</dl>
                <div class="simple-card-charges"><span>شحن <x-ui.money :cents="$order->shipping_cents" /></span>@if($order->discount_cents)<span>خصم <x-ui.money :cents="$order->discount_cents" /></span>@endif @if($order->extra_cents)<span>إضافات <x-ui.money :cents="$order->extra_cents" /></span>@endif</div>
                <div class="simple-card-total"><span>الإجمالي</span><strong><x-ui.money :cents="$order->total_cents" /></strong></div>
                @if($order->deposit_cents > 0)<div class="simple-card-deposit"><span>عربون <x-ui.money :cents="$order->deposit_cents" /></span><strong>{{ $order->status === 'collected' ? 'تم تحصيل الباقي' : 'متبقي' }} <x-ui.money :cents="$order->remaining_cents" /></strong></div>@endif
                <footer><a class="btn btn-soft btn-sm" href="{{ route('admin.simple-orders.show', $order) }}">عرض الطلب</a><a class="btn btn-outline btn-sm" href="{{ route('admin.simple-orders.edit', $order) }}">تعديل</a>@if($order->attachments->isNotEmpty())<a class="btn btn-primary btn-sm" href="{{ route('admin.simple-orders.pdfs', $order) }}"><i data-lucide="download" aria-hidden="true"></i>تنزيل PDF ({{ $order->attachments->count() }})</a>@endif</footer>
            </article>@endforeach
        </div><div class="pagination-wrap">{{ $rows->links() }}</div>
        @endif
    </x-ui.panel>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
