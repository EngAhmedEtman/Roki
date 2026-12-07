@extends('layouts.admin')
@section('title', 'الأوردرات البسيطة')
@section('content')
<div class="simple-accounts simple-order-page">
    <x-ui.page-header title="الأوردرات البسيطة" description="بيانات العميل، الأصناف، والإجمالي — من غير حسابات أو تحريك مخزون."><a class="btn btn-primary" href="{{ route('admin.simple-orders.create') }}"><i data-lucide="plus" aria-hidden="true"></i>أوردر جديد</a></x-ui.page-header>
    <x-ui.panel title="الأوردرات المسجلة" icon="clipboard-list" :flush="true">
        <form method="get" action="{{ route('admin.simple-orders.index') }}" class="simple-history-filters"><x-ui.input name="q" label="بحث" :value="$filters['q'] ?? ''" placeholder="رقم الأوردر، اسم العميل أو الهاتف…" /><x-ui.select name="status" label="الحالة" :options="\App\Models\SimpleOrder::STATUSES" placeholder="كل الحالات" :value="$filters['status'] ?? ''" /><button type="submit" class="btn btn-outline">بحث</button>@if(array_filter($filters))<a class="btn btn-ghost" href="{{ route('admin.simple-orders.index') }}">مسح الفلتر</a>@endif</form>
        @if($rows->isEmpty())<x-ui.empty icon="clipboard-pen" title="لا توجد أوردرات هنا بعد" text="سجّل أول أوردر بالبيانات والأسعار اللي تختارها."><a class="btn btn-primary" href="{{ route('admin.simple-orders.create') }}">أوردر جديد</a></x-ui.empty>@else
        <x-ui.table><thead><tr><th>الأوردر</th><th>العميل</th><th>موعد التسليم</th><th>الحالة</th><th class="num">الإجمالي</th><th>الإجراء</th></tr></thead><tbody>
            @foreach($rows as $order)<tr><td data-label="الأوردر"><a class="cell-title" href="{{ route('admin.simple-orders.show', $order) }}"><bdi>{{ $order->code }}</bdi></a><small class="cell-sub">{{ $order->items_count }} بند</small></td><td data-label="العميل"><div>{{ $order->customer_name }}<small class="cell-sub"><bdi>{{ $order->phone }}</bdi></small></div></td><td data-label="موعد التسليم">{{ $order->delivery_date?->format('Y/m/d') ?? '—' }}</td><td data-label="الحالة"><span class="badge tone-{{ $order->status === 'done' ? 'success' : ($order->status === 'cancelled' ? 'neutral' : 'primary') }}">{{ \App\Models\SimpleOrder::STATUSES[$order->status] }}</span></td><td class="num" data-label="الإجمالي"><x-ui.money :cents="$order->total_cents" /></td><td data-label="الإجراء"><a class="btn btn-soft btn-sm" href="{{ route('admin.simple-orders.show', $order) }}">عرض</a> <a class="btn btn-ghost btn-sm" href="{{ route('admin.simple-orders.edit', $order) }}">تعديل</a></td></tr>@endforeach
        </tbody></x-ui.table><div class="pagination-wrap">{{ $rows->links() }}</div>
        @endif
    </x-ui.panel>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
