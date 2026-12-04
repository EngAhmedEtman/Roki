@extends('layouts.admin')
@section('title', $customer->name)
@php $statusTones = ['new' => 'info', 'preparing' => 'warning', 'approval' => 'violet', 'production' => 'warning', 'ready' => 'primary', 'shipped' => 'info', 'delivered' => 'success', 'completed' => 'success', 'cancelled' => 'danger']; @endphp
@section('content')
    <x-ui.page-header :title="$customer->name" :description="$customer->address" :back="route('admin.customers')" :crumbs="['العملاء' => route('admin.customers'), $customer->name => null]">
        <a class="btn btn-outline" href="https://wa.me/{{ preg_replace('/^0/', '20', preg_replace('/\D/', '', $customer->phone)) }}" target="_blank" rel="noopener"><i data-lucide="message-circle"></i>واتساب</a>
        @can('orders.create')<a class="btn btn-primary" href="{{ route('admin.orders.create', ['phone' => $customer->phone]) }}"><i data-lucide="plus"></i>طلب جديد</a>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="التليفون" :value="$customer->phone" icon="phone" tone="neutral" />
        <x-ui.metric label="عدد الطلبات" :value="$orders->count()" icon="clipboard-list" tone="primary" />
        <x-ui.metric label="إجمالي المشتريات" :cents="(int) $orders->where('status', '!=', 'cancelled')->sum('total_cents')" icon="shopping-bag" tone="success" />
    </div>

    <x-ui.panel title="الطلبات" flush>
        @if($orders->isEmpty())
            <x-ui.empty title="لا توجد طلبات" icon="clipboard-list" />
        @else
            <x-ui.table>
                <thead><tr><th>الطلب</th><th>الحالة</th><th class="num">الإجمالي</th><th class="num">المتبقي</th></tr></thead>
                <tbody>
                    @foreach($orders as $o)
                        <tr>
                            <td class="cell-main"><a class="cell-title" href="{{ route('admin.orders.show', $o) }}">{{ $o->code }}</a><span class="cell-sub">{{ $o->created_at->timezone('Africa/Cairo')->format('d/m/Y') }} · {{ $o->items_summary }}</span></td>
                            <td data-label="الحالة"><x-ui.badge :tone="$statusTones[$o->status] ?? 'neutral'">{{ \App\Models\CustomerOrder::STATUSES[$o->status] }}</x-ui.badge></td>
                            <td data-label="الإجمالي" class="num"><x-ui.money :cents="$o->total_cents" /></td>
                            <td data-label="المتبقي" class="num"><x-ui.money :cents="$o->balance_cents" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>
@endsection
