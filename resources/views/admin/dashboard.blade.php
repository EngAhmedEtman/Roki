@extends('layouts.admin')
@section('title', 'الرئيسية')
@php
    $user = auth()->user();
    $hour = (int) now('Africa/Cairo')->format('G');
    $greeting = $hour < 12 ? 'صباح الخير' : 'مساء الخير';
    $statusTones = ['new' => 'info', 'preparing' => 'warning', 'approval' => 'violet', 'production' => 'warning', 'ready' => 'primary', 'shipped' => 'info', 'delivered' => 'success', 'completed' => 'success', 'cancelled' => 'danger'];
@endphp
@section('content')
    <x-ui.page-header :title="$greeting.'، '.\Illuminate\Support\Str::before($user->name, ' ')" :description="now('Africa/Cairo')->locale('ar')->translatedFormat('l j F Y')">
        @can('orders.create')<a class="btn btn-primary" href="{{ route('admin.orders.create') }}"><i data-lucide="plus"></i>طلب جديد</a>@endcan
    </x-ui.page-header>

    @can('users.manage')
        @if(! \App\Models\Setting::where('key', 'system_initialized')->exists())
            <div class="callout tone-info mb-4 row-between flex-wrap"><div><strong>ابدأ من هنا:</strong> ضيف الشريكين والحسابات وأرصدة البداية.</div><a class="btn btn-primary btn-sm" href="{{ route('admin.setup') }}">إعداد البداية</a></div>
        @endif
    @endcan

    @isset($daily)
        <div class="metrics">
            <x-ui.metric label="طلبات جديدة اليوم" :value="$daily['summary']['طلبات جديدة'] ?? 0" icon="clipboard-list" tone="primary" :hint="'بقيمة '.\App\Support\Money::number($daily['summary']['قيمة الطلبات الجديدة'] ?? 0, true).' ج.م'" :href="route('admin.orders.index')" />
            <x-ui.metric label="اتسلّمت اليوم" :value="$daily['summary']['طلبات تم تسليمها'] ?? 0" icon="package-check" tone="success" />
            @isset($monthly)
                <x-ui.metric label="مبيعات الشهر" :cents="$monthly['summary']['صافي المبيعات'] ?? 0" icon="shopping-bag" tone="info" :href="route('admin.reports.monthly')" />
                <x-ui.metric label="صافي ربح الشهر" :cents="$monthly['summary']['صافي الربح'] ?? 0" icon="trending-up" :tone="($monthly['summary']['صافي الربح'] ?? 0) >= 0 ? 'success' : 'danger'" :href="route('admin.reports.monthly')" />
            @endisset
        </div>
    @endisset

    @isset($myCommission)
        <x-ui.panel title="عمولتي" :description="$myCommission['label'].' · بتتصرف '.$myCommission['schedule']" icon="percent" tone="success" class="mb-4">
            <div class="metrics" style="margin-bottom:0">
                <x-ui.metric label="مستحقة ليك دلوقتي" :cents="$myCommission['due']" icon="wallet" tone="success" />
                <x-ui.metric label="لسه ماجاش ميعادها" :cents="$myCommission['upcoming']" icon="clock" tone="warning" :hint="$myCommission['next_due_on'] ? 'أقرب ميعاد '.\Carbon\Carbon::parse($myCommission['next_due_on'])->format('d/m/Y') : null" />
                <x-ui.metric label="عمولة الشهر ده" :cents="$myCommission['this_month']" icon="calendar" tone="info" />
                <x-ui.metric label="اتصرفلك" :cents="$myCommission['paid']" icon="check-check" tone="neutral" :hint="$myCommission['pending'].' طلب لسه ماتسلمش'" />
            </div>
            @if($myCommission['orders']->isNotEmpty())
                <details class="mt-3">
                    <summary class="link text-sm">آخر الطلبات اللي عليها عمولة</summary>
                    <div class="list-rows mt-2">
                        @foreach($myCommission['orders'] as $o)
                            <div><span>{{ $o->code }} · {{ $o->customer_name }}<span class="cell-sub">اتسلم {{ $o->delivered_on->format('d/m') }} · تستحق {{ \Carbon\Carbon::parse($o->commission_due_on)->format('d/m') }}</span></span><x-ui.money :cents="$o->commission_cents" /></div>
                        @endforeach
                    </div>
                </details>
            @endif
        </x-ui.panel>
    @endisset

    <div class="grid grid-sidebar">
        <div class="stack">
            @isset($monthly)
                @if(! empty($monthly['chart']))
                    @php $maximum = max(1, max(array_column($monthly['chart'], 'المبيعات'))); @endphp
                    <x-ui.panel title="مبيعات الشهر يوم بيوم" icon="chart-column">
                        <x-slot:actions><a class="btn btn-ghost btn-sm" href="{{ route('admin.reports.monthly') }}">التقرير الكامل</a></x-slot:actions>
                        <div class="bars" role="img" aria-label="المبيعات اليومية للشهر الحالي">
                            @foreach($monthly['chart'] as $day)
                                <span style="height: {{ max(1, intdiv($day['المبيعات'] * 100, $maximum)) }}%" title="{{ $day['اليوم'] }}: {{ \App\Support\Money::number($day['المبيعات'], true) }} ج.م"></span>
                            @endforeach
                        </div>
                        <div class="bars-axis"><span>{{ $monthly['chart'][0]['اليوم'] ?? '' }}</span><span>{{ end($monthly['chart'])['اليوم'] ?? '' }}</span></div>
                        <dl class="kv mt-4 pt-4 border-t border-slate-100">
                            @foreach(['مجمل الربح', 'المصروفات العامة', 'الرواتب', 'الإيرادات الأخرى'] as $key)
                                <div><dt>{{ $key }}</dt><dd><x-ui.money :cents="$monthly['summary'][$key] ?? 0" /></dd></div>
                            @endforeach
                        </dl>
                    </x-ui.panel>
                @endif
            @endisset

            @isset($recentOrders)
                <x-ui.panel title="آخر الطلبات" icon="clipboard-list" flush>
                    <x-slot:actions><a class="btn btn-ghost btn-sm" href="{{ route('admin.orders.index') }}">كل الطلبات</a></x-slot:actions>
                    @if($recentOrders->isEmpty())
                        <x-ui.empty title="لا توجد طلبات بعد" icon="clipboard-list" />
                    @else
                        <x-ui.table>
                            <thead><tr><th>الطلب</th><th>الحالة</th><th class="num">الإجمالي</th><th class="num">المتبقي</th></tr></thead>
                            <tbody>
                                @foreach($recentOrders as $order)
                                    <tr>
                                        <td class="cell-main"><a class="cell-title" href="{{ route('admin.orders.show', $order) }}">{{ $order->code }} · {{ $order->customer_name }}</a><span class="cell-sub">{{ $order->items_summary ?? '' }}</span></td>
                                        <td data-label="الحالة"><x-ui.badge :tone="$statusTones[$order->status] ?? 'neutral'">{{ \App\Models\CustomerOrder::STATUSES[$order->status] ?? $order->status }}</x-ui.badge></td>
                                        <td data-label="الإجمالي" class="num"><x-ui.money :cents="$order->total_cents" /></td>
                                        <td data-label="المتبقي" class="num"><x-ui.money :cents="$order->balance_cents" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-ui.table>
                    @endif
                </x-ui.panel>
            @endisset
        </div>

        <div class="stack">
            <x-ui.panel title="محتاج تعمل" icon="bell" tone="warning" flush>
                @if(empty($attention))
                    <x-ui.empty title="كله تمام" text="مفيش حاجة متأخرة أو مستنية مراجعة." icon="circle-check" />
                @else
                    <div class="list-rows">
                        @foreach($attention as $item)
                            <a class="list-row" href="{{ $item['url'] }}"><span>{{ $item['label'] }}</span><x-ui.badge tone="warning">{{ $item['count'] }}</x-ui.badge></a>
                        @endforeach
                    </div>
                @endif
            </x-ui.panel>

            @isset($accounts)
                <x-ui.panel title="الأرصدة" icon="wallet" flush>
                    <x-slot:actions>@can('accounts.view')<a class="btn btn-ghost btn-sm" href="{{ route('admin.treasury') }}">الخزنة</a>@endcan</x-slot:actions>
                    <div class="list-rows">
                        @foreach($accounts->where('type', '!=', 'courier') as $account)
                            <div><span>{{ $account->name }}</span><x-ui.money :cents="$balances[$account->id] ?? 0" /></div>
                        @endforeach
                        @foreach($accounts->where('type', 'courier') as $account)
                            <div><span class="text-muted">{{ $account->name }} (مستحق)</span><x-ui.money :cents="$balances[$account->id] ?? 0" class="text-warning" /></div>
                        @endforeach
                        <div style="background: var(--surface-muted)"><strong>الإجمالي المتاح</strong><strong><x-ui.money :cents="$accounts->where('type', '!=', 'courier')->sum(fn ($a) => $balances[$a->id] ?? 0)" /></strong></div>
                    </div>
                </x-ui.panel>
            @endisset

            @isset($employee)
                <x-ui.panel title="عهدتك" icon="briefcase">
                    <p class="text-2xl font-bold"><x-ui.money :cents="$ownBalance" /></p>
                    @can('custody.own')
                        <div class="flex gap-2 mt-3 flex-wrap">
                            <a class="btn btn-soft btn-sm" href="{{ route('admin.my-custody') }}">عهدتي وطلباتي</a>
                            <a class="btn btn-ghost btn-sm" href="{{ route('admin.my-custody', ['new' => 'expense']) }}">مصروف</a>
                        </div>
                    @endcan
                </x-ui.panel>
            @endisset

            <x-ui.panel title="اختصارات" icon="zap" tone="violet">
                <div class="quick-grid">
                    @can('expenses.create')<a href="{{ route('admin.expenses', ['new' => 1]) }}"><span class="icon-tile tone-danger"><i data-lucide="receipt"></i></span>مصروف</a>@endcan
                    @can('inventory.purchase')<a href="{{ route('admin.purchases.create') }}"><span class="icon-tile tone-violet"><i data-lucide="shopping-cart"></i></span>شراء</a>@endcan
                    @can('courier.settle')<a href="{{ route('admin.courier') }}"><span class="icon-tile tone-warning"><i data-lucide="truck"></i></span>أراميكس</a>@endcan
                    @can('reports.daily')<a href="{{ route('admin.reports.daily') }}"><span class="icon-tile tone-info"><i data-lucide="calendar-days"></i></span>تقرير اليوم</a>@endcan
                    @can('inventory.view')<a href="{{ route('admin.products') }}"><span class="icon-tile tone-success"><i data-lucide="package"></i></span>المخزون</a>@endcan
                    @can('partners.view')<a href="{{ route('admin.partners') }}"><span class="icon-tile"><i data-lucide="users"></i></span>الشركاء</a>@endcan
                </div>
            </x-ui.panel>
        </div>
    </div>
@endsection
