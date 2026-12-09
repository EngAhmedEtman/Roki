@extends('layouts.admin')
@section('title', 'الأوردرات البسيطة')
@section('content')
<div class="simple-accounts simple-order-page simple-order-index" data-simple-order-list data-view="{{ $viewMode }}">
    <x-ui.page-header title="الأوردرات البسيطة" description="كل الطلبات وتصميماتها، ومتابعة سريعة للتوصيل والتحصيل."><a class="btn btn-primary" href="{{ route('admin.simple-orders.create') }}"><i data-lucide="plus" aria-hidden="true"></i>أوردر جديد</a></x-ui.page-header>
    @if($errors->any())<div class="callout tone-danger mb-3" role="alert">{{ $errors->first() }}</div>@endif
    <div class="simple-list-feedback" data-list-feedback role="status" aria-live="polite" hidden><span data-list-message></span> <a href="{{ request()->fullUrl() }}" data-list-refresh hidden>تحديث القائمة</a></div>
    <x-ui.panel :flush="true">
        <form method="get" action="{{ route('admin.simple-orders.index') }}" class="simple-history-filters simple-list-filters">
            <input type="hidden" name="view" value="{{ $viewMode }}">
            <x-ui.input name="q" label="بحث عن طلب" :value="$filters['q'] ?? ''" placeholder="العميل، الهاتف، رقم الطلب أو أراميكس…" />
            <div class="field"><label class="field__label" for="simple-status-filter">الحالة</label><select name="status" id="simple-status-filter"><option value="">كل الحالات</option>@foreach(\App\Models\SimpleOrder::STATUSES + \App\Models\SimpleOrder::LEGACY_STATUSES as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label class="field__label" for="simple-followup-filter">المتابعة</label><select name="followup" id="simple-followup-filter"><option value="all" @selected($filters['followup'] === 'all')>كل الطلبات</option><option value="undelivered" @selected($filters['followup'] === 'undelivered')>لم يتم توصيلها</option><option value="uncollected" @selected($filters['followup'] === 'uncollected')>لم يتم تحصيلها</option></select></div>
            <div class="field"><label class="field__label" for="simple-sort-filter">ترتيب الطلبات</label><select name="sort" id="simple-sort-filter">@foreach(['newest' => 'الأحدث أولًا', 'oldest' => 'الأقدم أولًا', 'undelivered_first' => 'غير الموصّل أولًا', 'uncollected_first' => 'بانتظار التحصيل أولًا', 'delivery_soon' => 'أقرب موعد تسليم'] as $key => $label)<option value="{{ $key }}" @selected($filters['sort'] === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="simple-filter-actions"><button type="submit" class="btn btn-primary"><i data-lucide="search" aria-hidden="true"></i>تطبيق</button><a class="btn btn-ghost" href="{{ route('admin.simple-orders.index', ['view' => $viewMode]) }}">مسح</a></div>
            <details class="simple-list-extra" @if(!empty($filters['from']) || !empty($filters['to']) || $filters['per_page'] == 50) open @endif><summary>التاريخ وعدد النتائج</summary><div class="simple-list-date-fields"><x-ui.input type="date" name="from" label="تاريخ الطلب من" :value="$filters['from'] ?? ''" /><x-ui.input type="date" name="to" label="إلى" :value="$filters['to'] ?? ''" /><div class="field"><label class="field__label" for="simple-per-page">في الصفحة</label><select name="per_page" id="simple-per-page"><option value="20" @selected($filters['per_page'] == 20)>20 طلب</option><option value="50" @selected($filters['per_page'] == 50)>50 طلب</option></select></div></div></details>
        </form>
        <div data-order-results>
            <div class="simple-list-toolbar">
                <div><strong>{{ number_format($rows->total()) }} طلب</strong><small>اختار الحالة من الطلب لتحديثها مباشرة</small></div>
                <nav class="simple-view-switch" aria-label="طريقة عرض الطلبات">@foreach(['rows' => ['list', 'صفوف'], 'cards' => ['layout-grid', 'كروت']] as $key => [$icon, $label])<a href="{{ route('admin.simple-orders.index', array_replace($filters, ['view' => $key])) }}" @class(['is-active' => $viewMode === $key]) @if($viewMode === $key) aria-current="true" @endif data-view-choice="{{ $key }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>@endforeach</nav>
            </div>
            <nav class="simple-status-chips" aria-label="تصفية حسب حالة الطلب">
                <a href="{{ route('admin.simple-orders.index', array_replace($filters, ['status' => ''])) }}" @class(['simple-status-chip', 'is-active' => empty($filters['status'])]) @if(empty($filters['status'])) aria-current="true" @endif>الكل <b>{{ $statusCounts->sum() }}</b></a>
                @foreach(\App\Models\SimpleOrder::STATUSES as $key => $label)<a href="{{ route('admin.simple-orders.index', array_replace($filters, ['status' => $key])) }}" data-state="{{ $key }}" @class(['simple-status-chip', 'is-active' => ($filters['status'] ?? '') === $key]) @if(($filters['status'] ?? '') === $key) aria-current="true" @endif>{{ $label }} <b>{{ $statusCounts[$key] ?? 0 }}</b></a>@endforeach
            </nav>
            @if($rows->isEmpty())
                <x-ui.empty icon="clipboard-list" title="لا توجد طلبات بهذه الفلاتر" text="غيّر البحث أو الفلاتر، أو أضف طلبًا جديدًا."><a class="btn btn-outline" href="{{ route('admin.simple-orders.index', ['view' => $viewMode]) }}">عرض كل الطلبات</a></x-ui.empty>
            @else
                <form id="aramex-bulk-form" method="get" action="{{ route('admin.simple-orders.aramex') }}" target="_blank" rel="noopener noreferrer" class="simple-aramex-bulk" data-aramex-bulk data-no-lock>
                    <label data-select-all-wrap hidden><input type="checkbox" data-select-all aria-label="تحديد الطلبات ذات كود أراميكس في الصفحة">تحديد الصفحة</label>
                    <span data-selection-count aria-live="polite">حدّد طلبات للاستعلام المجمع</span>
                    <button type="button" class="btn btn-ghost btn-sm" data-selection-clear hidden>إلغاء التحديد</button>
                    <button type="submit" class="btn btn-outline btn-sm"><i data-lucide="truck" aria-hidden="true"></i>استعلام أراميكس <span data-bulk-count></span><i data-lucide="external-link" aria-hidden="true"></i></button>
                </form>
                <div class="simple-order-cards simple-order-list" data-order-layout="{{ $viewMode }}">
                    @foreach($rows as $order)
                        @php($trackingCode = \App\Support\AramexTracking::code($order->aramex_code))
                        <article class="simple-order-card" data-order-id="{{ $order->id }}" data-state="{{ $order->status }}">
                            <div class="simple-list-identity">
                                <div class="simple-list-heading">@if($trackingCode)<input type="checkbox" name="orders[]" value="{{ $order->id }}" form="aramex-bulk-form" data-track-order aria-label="تحديد {{ $order->code }} للاستعلام">@endif<a class="cell-title" href="{{ route('admin.simple-orders.show', $order) }}"><small><bdi>{{ $order->code }}</bdi></small><strong>{{ $order->customer_name }}</strong></a></div>
                                <div class="simple-list-contact"><bdi>{{ $order->phone }}</bdi>@if($order->alternate_phone)<span> · </span><bdi>{{ $order->alternate_phone }}</bdi>@endif</div>
                                <div class="simple-list-dates"><span>الطلب {{ $order->created_at->timezone('Africa/Cairo')->format('d/m/Y') }}</span>@if($order->delivery_date)<span>التسليم {{ $order->delivery_date->format('d/m/Y') }}</span>@endif</div>
                                @if($order->aramex_code)<div class="simple-list-tracking">أراميكس <bdi>{{ $order->aramex_code }}</bdi></div>@endif
                                @if($order->address)<p class="simple-list-address" title="{{ $order->address }}">{{ $order->address }}</p>@endif
                                @if($order->notes)<p class="simple-list-address" title="{{ $order->notes }}">{{ $order->notes }}</p>@endif
                            </div>
                            <div class="simple-list-products">
                                <div class="simple-order-card-images">@foreach($order->items->sortByDesc(fn ($item) => (bool) $item->image_path)->take(4) as $item)<div class="simple-order-card-product">@if($item->image_path)<a href="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" target="_blank" rel="noopener noreferrer" aria-label="تكبير تصميم {{ $item->title }}"><img src="{{ route('admin.simple-orders.items.image', [$order, $item]) }}" alt="{{ $item->title }}" loading="lazy" width="96" height="96"></a>@else<div class="simple-image-placeholder" aria-hidden="true"><i data-lucide="package"></i></div>@endif<div><strong>{{ $item->title }}</strong><small>{{ $item->quantity }} × <x-ui.money :cents="$item->unit_price_cents" /></small></div></div>@endforeach</div>
                                @if($order->items->count() > 4)<a class="simple-card-more" href="{{ route('admin.simple-orders.show', $order) }}">+ {{ $order->items->count() - 4 }} أصناف أخرى</a>@endif
                            </div>
                            <div class="simple-list-money"><div class="simple-card-total"><span>الإجمالي</span><strong><x-ui.money :cents="$order->total_cents" /></strong></div>@if($order->deposit_cents > 0)<div class="simple-card-deposit"><span>العربون</span><strong><x-ui.money :cents="$order->deposit_cents" /></strong></div>@endif<div class="simple-list-remaining"><span data-remaining-label>{{ $order->status === 'collected' ? 'تم تحصيل الباقي' : 'المتبقي' }}</span><strong><x-ui.money :cents="$order->remaining_cents" /></strong></div></div>
                            <div class="simple-list-controls">
                                @include('admin.simple-orders.status-form', ['order' => $order])
                                <footer><a class="btn btn-soft btn-sm" href="{{ route('admin.simple-orders.show', $order) }}">عرض</a><a class="btn btn-outline btn-sm" href="{{ route('admin.simple-orders.edit', $order) }}">تعديل</a>@if($order->attachments->isNotEmpty())<a class="btn btn-outline btn-sm" href="{{ route('admin.simple-orders.pdfs', $order) }}"><i data-lucide="download" aria-hidden="true"></i>PDF ({{ $order->attachments->count() }})</a>@endif</footer>
                                @if($trackingCode)<a class="simple-aramex-link" href="{{ \App\Support\AramexTracking::url([$trackingCode]) }}" target="_blank" rel="noopener noreferrer"><i data-lucide="truck" aria-hidden="true"></i>استعلام أراميكس<i data-lucide="external-link" aria-hidden="true"></i></a>@else<small class="simple-no-tracking">{{ $order->aramex_code ? 'عدّل كود أراميكس للاستعلام' : 'أضف كود أراميكس للاستعلام' }}</small>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
            <div class="pagination-wrap">{{ $rows->links() }}</div>
        </div>
    </x-ui.panel>
</div>
@endsection
@section('quick-add')<a href="{{ route('admin.simple-orders.create') }}"><span class="icon-tile"><i data-lucide="clipboard-plus" aria-hidden="true"></i></span>أوردر جديد</a>@endsection
