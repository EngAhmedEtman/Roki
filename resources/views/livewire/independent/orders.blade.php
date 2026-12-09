@php
    use App\Models\SimpleOrder;
    $filterCount = (int)($q!=='')+(int)($status!=='')+(int)($followup!=='all')+(int)($sort!=='newest')+(int)($from!=='')+(int)($to!=='');
@endphp
<div class="iw-workspace simple-accounts simple-order-page simple-order-index" data-independent-page="orders" data-view="{{ $viewMode }}">
    <x-independent.navigation active="orders" />
    <header class="iw-header"><div><p class="iw-eyebrow">المتابعة المستقلة</p><h1>الأوردرات البسيطة</h1><p>صور التصميم، حالة الطلب، والتحصيل.</p></div>@can('simple_orders.create')<a href="{{ route('admin.simple-orders.create') }}" wire:navigate class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>أوردر جديد</a>@endcan</header>
    @if($notice)<div class="iw-notice" role="status">{{ $notice }}</div>@endif
    @if($errors->any())<div class="iw-errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="iw-surface"><div class="iw-toolbar"><div><h2>{{ number_format($rows->total()) }} طلب</h2><p>اختار الحالة من الطلب لتحديثها مباشرة.</p></div><div class="iw-order-tools"><nav class="simple-view-switch" aria-label="طريقة عرض الطلبات"><button type="button" wire:click="setView('rows')" @class(['is-active'=>$viewMode==='rows'])><i data-lucide="list" aria-hidden="true"></i>صفوف</button><button type="button" wire:click="setView('cards')" @class(['is-active'=>$viewMode==='cards'])><i data-lucide="layout-grid" aria-hidden="true"></i>كروت</button></nav><x-independent.filters :count="$filterCount">
        <x-independent.field label="بحث عن طلب" model="filterForm.q" placeholder="العميل، الهاتف، رقم الطلب أو أراميكس…" :span="true" maxlength="100" />
        <x-independent.field label="الحالة" model="filterForm.status"><option value="">كل الحالات</option>@foreach(SimpleOrder::STATUSES+SimpleOrder::LEGACY_STATUSES as $key=>$label)<option value="{{ $key }}">{{ $label }} ({{ $statusCounts[$key]??0 }})</option>@endforeach</x-independent.field>
        <x-independent.field label="المتابعة" model="filterForm.followup"><option value="all">كل الطلبات</option><option value="undelivered">لم يتم توصيلها</option><option value="uncollected">لم يتم تحصيلها</option></x-independent.field>
        <x-independent.field label="ترتيب الطلبات" model="filterForm.sort">@foreach(['newest'=>'الأحدث أولًا','oldest'=>'الأقدم أولًا','undelivered_first'=>'غير الموصّل أولًا','uncollected_first'=>'بانتظار التحصيل أولًا','delivery_soon'=>'أقرب موعد تسليم'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-independent.field>
        <x-independent.field label="في الصفحة" model="filterForm.per_page"><option value="20">20 طلب</option><option value="50">50 طلب</option></x-independent.field>
        <x-independent.field label="تاريخ الطلب من" model="filterForm.from" type="date" /><x-independent.field label="إلى" model="filterForm.to" type="date" />
    </x-independent.filters></div></div>
    @if($rows->isEmpty())<div class="iw-empty"><i data-lucide="clipboard-list" aria-hidden="true"></i><h3>لا توجد طلبات بهذه الفلاتر</h3><p>غيّر التصفية أو أضف طلبًا جديدًا.</p>@can('simple_orders.create')<a href="{{ route('admin.simple-orders.create') }}" wire:navigate class="btn btn-soft">أوردر جديد</a>@endcan</div>@else
        <div class="simple-aramex-bulk" x-data="{ tracking: false }"><label><input type="checkbox" wire:change="selectAll($event.target.checked)" aria-label="تحديد الطلبات ذات كود أراميكس في الصفحة">تحديد الصفحة</label><span>{{ count($selected) ? count($selected).' طلب محدد':'حدّد طلبات للاستعلام المجمع' }}</span>@if($selected)<button type="button" class="btn btn-ghost btn-sm" wire:click="selectAll(false)">إلغاء التحديد</button>@endif<button type="button" class="btn btn-outline btn-sm" @disabled(!$selected) :disabled="tracking" @click="tracking=true; let tab=window.open('about:blank','_blank'); if(tab)tab.opener=null; $wire.trackingUrl().then(url=>{if(url){if(tab)tab.location=url;else window.location.href=url;}else tab?.close();}).catch(()=>tab?.close()).finally(()=>tracking=false)"><i data-lucide="truck" aria-hidden="true"></i>استعلام أراميكس @if($selected)({{ count($selected) }})@endif</button></div>
        @include('livewire.independent.order-rows')
    @endif<div class="pagination-wrap">{{ $rows->links() }}</div></section>
</div>
