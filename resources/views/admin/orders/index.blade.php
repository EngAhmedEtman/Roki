@extends('layouts.admin')
@section('title', 'الطلبات')
@php
    $statusTones = ['new' => 'info', 'preparing' => 'warning', 'approval' => 'violet', 'production' => 'warning', 'ready' => 'primary', 'shipped' => 'info', 'delivered' => 'success', 'completed' => 'success', 'cancelled' => 'danger'];
    $payTones = ['unpaid' => 'danger', 'deposit' => 'warning', 'with_courier' => 'info', 'paid' => 'success'];
    $methods = ['aramex' => 'أراميكس', 'employee' => 'موظف', 'pickup' => 'استلام'];
@endphp
@section('content')
    <x-ui.page-header title="الطلبات" description="تابع التجهيز والشحن والتحصيل لكل طلب.">
        @can('courier.view')<a class="btn btn-outline" href="{{ route('admin.courier') }}"><i data-lucide="truck"></i>تحصيلات أراميكس</a>@endcan
        @can('orders.create')<a class="btn btn-primary" href="{{ route('admin.orders.create') }}"><i data-lucide="plus"></i>طلب جديد</a>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="تحت التنفيذ" :value="$stats['active']" icon="loader" tone="primary" />
        <x-ui.metric label="تسليمها النهارده" :value="$stats['today']" icon="calendar-check" tone="warning" />
        <x-ui.metric label="المتبقي تحصيله" :value="\App\Models\CustomerOrder::money((int) $stats['balance'])" icon="wallet" tone="success" hint="كل الطلبات غير الملغاة" />
        @can('courier.view')<x-ui.metric label="عند أراميكس" :value="$stats['courier']" icon="truck" tone="info" :href="route('admin.courier')" />@endcan
    </div>

    <x-ui.filters :reset="route('admin.orders.index')">
        <x-ui.input name="q" label="بحث" :value="$filters['q'] ?? ''" placeholder="رقم الطلب، العميل، التليفون، كود أراميكس" />
        <x-ui.select name="status" label="الحالة" :options="\App\Models\CustomerOrder::STATUSES" :value="$filters['status'] ?? ''" placeholder="كل الحالات" />
        <x-ui.select name="payment_status" label="الدفع" :options="\App\Models\CustomerOrder::PAYMENT_STATUSES" :value="request('payment_status')" placeholder="الكل" />
        <x-ui.select name="source" label="المصدر" :options="\App\Models\CustomerOrder::SOURCES" :value="request('source')" placeholder="الكل" />
        <x-ui.select name="delivery_method" label="التسليم" :options="$methods" :value="request('delivery_method')" placeholder="الكل" />
        @can('employees.view')<x-ui.select name="sales_employee_id" label="الموظف" :options="\App\Models\Employee::orderBy('name')->pluck('name', 'id')" :value="request('sales_employee_id')" placeholder="الكل" />@endcan
        <div class="field" style="flex:0 0 auto">
            <span class="field__label">&nbsp;</span>
            <div class="flex gap-3">
                <label class="check"><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue'))> متأخر</label>
                <label class="check"><input type="checkbox" name="archived" value="1" @checked(request()->boolean('archived'))> الأرشيف</label>
                @can('orders.view_costs')<label class="check"><input type="checkbox" name="no_cost" value="1" @checked(request()->boolean('no_cost'))> ناقصها تكلفة</label><label class="check"><input type="checkbox" name="no_courier_cost" value="1" @checked(request()->boolean('no_courier_cost'))> ناقصها شحن أراميكس</label>@endcan
            </div>
        </div>
    </x-ui.filters>

    <x-ui.panel :title="'الطلبات ('.number_format($orders->total()).')'" flush>
        @if($orders->isEmpty())
            <x-ui.empty title="مفيش طلبات في العرض ده" text="ضيف أول طلب أو غيّر الفلاتر." icon="clipboard-list">
                @can('orders.create')<a class="btn btn-primary" href="{{ route('admin.orders.create') }}"><i data-lucide="plus"></i>طلب جديد</a>@endcan
            </x-ui.empty>
        @else
            <x-ui.table>
                <thead><tr><th>الطلب</th><th>البنود</th><th>الحالة</th><th>التسليم</th><th class="num">الإجمالي</th><th class="num">المتبقي</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($orders as $order)
                        <tr @class(['is-muted' => $order->trashed()])>
                            <td class="cell-main">
                                <a class="cell-title" href="{{ $order->trashed() ? '#' : route('admin.orders.show', $order) }}">{{ $order->code }} · {{ $order->customer_name }}</a>
                                <span class="cell-sub"><bdi>{{ $order->phone }}</bdi> · {{ $order->created_at->timezone('Africa/Cairo')->format('d/m h:i A') }}</span>
                            </td>
                            <td data-label="البنود"><span class="text-muted">{{ $order->items_summary }}</span></td>
                            <td data-label="الحالة">
                                <x-ui.badge :tone="$statusTones[$order->status] ?? 'neutral'">{{ \App\Models\CustomerOrder::STATUSES[$order->status] }}</x-ui.badge>
                                @if($order->trashed())<x-ui.badge tone="neutral">مؤرشف</x-ui.badge>@endif
                            </td>
                            <td data-label="التسليم">
                                {{ $methods[$order->delivery_method] ?? '—' }}
                                <span class="cell-sub @if($order->delivery_date && $order->delivery_date->lt(today('Africa/Cairo')) && ! in_array($order->status, ['delivered', 'completed', 'cancelled'], true)) text-danger @endif">{{ $order->delivery_date?->format('d/m/Y') ?? 'بدون ميعاد' }}@if($order->aramex_code) · <bdi>{{ $order->aramex_code }}</bdi>@endif</span>
                            </td>
                            <td data-label="الإجمالي" class="num">{{ \App\Models\CustomerOrder::money($order->total_cents) }}</td>
                            <td data-label="المتبقي" class="num">
                                <span @class(['font-bold', 'text-warning' => $order->balance_cents > 0])>{{ \App\Models\CustomerOrder::money($order->balance_cents) }}</span>
                                <span class="cell-sub"><x-ui.badge :tone="$payTones[$order->payment_status] ?? 'neutral'" plain>{{ \App\Models\CustomerOrder::PAYMENT_STATUSES[$order->payment_status] }}</x-ui.badge></span>
                            </td>
                            <td class="actions">
                                @if($order->trashed())
                                    @can('orders.archive')<form method="POST" action="{{ route('admin.orders.restore', $order->id) }}">@csrf<button class="btn btn-soft btn-sm">استرجاع</button></form>@endcan
                                @else
                                    @if(auth()->user()->can('orders.edit') && auth()->user()->worksOnOrder($order))<a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.orders.edit', $order) }}" title="تعديل" aria-label="تعديل {{ $order->code }}"><i data-lucide="pencil"></i></a>@endif
                                    <a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.orders.show', $order) }}" title="التفاصيل" aria-label="تفاصيل {{ $order->code }}"><i data-lucide="chevron-left"></i></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            @if($orders->hasPages())<div class="pagination-wrap">{{ $orders->links() }}</div>@endif
        @endif
    </x-ui.panel>
@endsection
