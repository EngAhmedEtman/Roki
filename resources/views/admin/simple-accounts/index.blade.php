@extends('layouts.admin')
@section('title', 'الحسابات المبسطة')
@php
    use App\Models\SimpleAccountEntry;
    use App\Support\CairoDate;
    use App\Support\Money;
    use Illuminate\Support\Str;
    $entryTypes = array_diff_key(SimpleAccountEntry::TYPES, ['courier_adjustment' => true]);
    if (!auth()->user()->can('independent_custody.manage')) $entryTypes = array_diff_key($entryTypes, ['custody_grant' => true, 'custody_return' => true]);
    $typeIcons = ['income' => 'plus', 'expense' => 'minus', 'courier_due' => 'truck', 'courier_collection' => 'hand-coins', 'custody_grant' => 'user-round-plus', 'custody_return' => 'undo-2'];
    $typeTones = ['income' => 'success', 'expense' => 'danger', 'courier_due' => 'warning', 'courier_collection' => 'primary', 'courier_adjustment' => 'neutral', 'custody_grant' => 'primary', 'custody_return' => 'info'];
    $month = $filters['month'];
    $periodLabel = $month === 'all' ? 'كل الفترات' : \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->locale('ar')->translatedFormat('F Y');
@endphp
@section('content')
<div class="simple-accounts" data-simple-accounts data-cash="{{ $summary['cash'] }}" data-courier="{{ $summary['courier'] }}" data-custody-balances="{{ $custodyHolders->mapWithKeys(fn ($holder) => [$holder->id => (int) ($holder->balance_cents ?? 0)])->toJson() }}">
    <x-ui.page-header title="الحسابات المبسطة" description="رصيدك واضح، وحركاتك كلها في مكان واحد.">
        @can('manual_stock.manage')<a class="btn btn-outline" href="{{ route('admin.manual-stock.index') }}"><i data-lucide="boxes" aria-hidden="true"></i>الستوك اليدوي</a>@endcan
        @if($book->started_on)<button type="button" class="btn btn-primary" data-modal-open="simple-entry-modal"><i data-lucide="plus" aria-hidden="true"></i>تسجيل حركة</button>@endif
    </x-ui.page-header>
    <div class="simple-balances">
        <section class="simple-balance simple-balance--cash" aria-labelledby="cash-label">
            <div class="simple-balance__head"><span id="cash-label">المتاح في الخزنة الرئيسية</span><i data-lucide="wallet" aria-hidden="true"></i></div>
            <p class="simple-balance__number @if($summary['cash'] < 0) amount-out @endif" data-current-cash><x-ui.money :cents="$summary['cash']" /></p>
            <p class="simple-balance__hint">معاك دلوقتي · بعد خصم العهد المسلّمة</p>
        </section>
        <section class="simple-balance" aria-labelledby="courier-label">
            <div class="simple-balance__head"><span id="courier-label">ليك عند شركة الشحن</span>@if($book->started_on)<button type="button" class="btn btn-ghost btn-sm simple-adjust-button" data-modal-open="simple-courier-adjustment" aria-label="تسوية رصيد شركة الشحن"><i data-lucide="sliders-horizontal" aria-hidden="true"></i><span>تسوية</span></button>@else<i data-lucide="truck" aria-hidden="true"></i>@endif</div>
            <p class="simple-balance__number" data-current-courier><x-ui.money :cents="$summary['courier']" /></p>
            <p class="simple-balance__hint">يُضاف للرصيد المتاح عند التحصيل فقط</p>
        </section>
    </div>
    @can('independent_custody.manage')<div class="simple-custody-strip"><span><i data-lucide="users" aria-hidden="true"></i>مع أصحاب العهد <strong data-total-custody><x-ui.money :cents="$summary['custody']" /></strong></span><a href="{{ route('admin.independent-custody.index') }}">إدارة العهد<i data-lucide="arrow-left" aria-hidden="true"></i></a></div>@endcan
    @if(! $book->started_on)
        <x-ui.panel title="ابدأ برصيدك الحالي" description="اكتب الأرقام اللي هتبدأ منها، حتى لو صفر. بتتسجل مرة واحدة." icon="flag" class="simple-opening">
            <form method="post" action="{{ route('admin.simple-accounts.open') }}" id="simple-opening-form" data-confirm="تأكيد أرصدة البداية؟ سيتم اعتمادها كنقطة بداية للحركات الجديدة.">
                @csrf
                <div class="form-grid form-grid--3">
                    <x-ui.money-input name="opening_cash" label="معاك كام حاليًا؟" :value="'0'" />
                    <x-ui.money-input name="opening_courier" label="ليك كام عند شركة الشحن؟" :value="'0'" />
                    <x-ui.input name="started_on" type="date" label="تاريخ البداية" :value="CairoDate::today()" :max="CairoDate::today()" required />
                </div>
                <div class="simple-form-footer"><p>الحركات الجديدة هتتحسب على الأرقام دي.</p><button type="submit" class="btn btn-primary">حفظ وبدء التسجيل</button></div>
            </form>
        </x-ui.panel>
    @else
        <form method="get" action="{{ route('admin.simple-accounts.index') }}" class="simple-period-filter">
            <div class="field"><label class="field__label" for="simple-month">الفترة</label><select id="simple-month" name="month"><option value="all" @selected($month === 'all')>كل الفترات</option>@foreach($months as $option)<option value="{{ $option }}" @selected($month === $option)>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $option)->locale('ar')->translatedFormat('F Y') }}</option>@endforeach</select></div>
            @if(! empty($filters['type']))<input type="hidden" name="type" value="{{ $filters['type'] }}">@endif
            @if(! empty($filters['category']))<input type="hidden" name="category" value="{{ $filters['category'] }}">@endif
            @if(! empty($filters['source']))<input type="hidden" name="source" value="{{ $filters['source'] }}">@endif
            <button type="submit" class="btn btn-outline">عرض الفترة</button>
            <p>ملخص المصروفات والجدول حسب الفترة. الأرصدة بالأعلى هي أرصدتك الحالية.</p>
        </form>
        <div class="simple-totals" aria-label="ملخص {{ $periodLabel }}">
            <div><span class="simple-total-label"><i data-lucide="trending-up" aria-hidden="true"></i>الإيرادات</span><x-ui.money :cents="$period['income']" /></div>
            <div><span class="simple-total-label"><i data-lucide="receipt" aria-hidden="true"></i>المصروفات</span><x-ui.money :cents="$period['expenses']" /></div>
            <div><span class="simple-total-label"><i data-lucide="hand-coins" aria-hidden="true"></i>تحصيل الشحن</span><x-ui.money :cents="$period['collected']" /></div>
        </div>
        <x-ui.panel title="مصروفاتك حسب التصنيف" :description="$periodLabel" icon="receipt" tone="danger" class="simple-expense-panel">
            <dl class="simple-categories">
                @foreach(SimpleAccountEntry::CATEGORIES as $category => $label)<div><dt>{{ $label }}</dt><dd><x-ui.money :cents="(int) ($period['categories'][$category] ?? 0)" /></dd></div>@endforeach
            </dl>
        </x-ui.panel>
        <x-ui.panel title="سجل الحركات" :description="$periodLabel.' · الحركات الملغاة تظل للمراجعة ولا تدخل في الأرصدة.'" icon="history" :flush="true" class="simple-history">
            <x-slot:actions><button type="button" class="btn btn-soft" data-modal-open="simple-entry-modal"><i data-lucide="plus" aria-hidden="true"></i>تسجيل حركة</button></x-slot:actions>
            <form method="get" action="{{ route('admin.simple-accounts.index') }}" class="simple-history-filters">
                <input type="hidden" name="month" value="{{ $month }}">
                <div class="field"><label class="field__label" for="filter-type">نوع الحركة</label><select name="type" id="filter-type"><option value="">كل الحركات</option>@foreach(SimpleAccountEntry::TYPES as $type => $label)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label class="field__label" for="filter-category">تصنيف المصروف</label><select name="category" id="filter-category"><option value="">كل التصنيفات</option>@foreach(SimpleAccountEntry::CATEGORIES as $category => $label)<option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label class="field__label" for="filter-source">المصدر</label><select name="source" id="filter-source"><option value="">كل المصادر</option>@foreach(['cash' => 'الخزنة الرئيسية', 'custody' => 'العهد', 'courier' => 'شركة الشحن'] as $key => $label)<option value="{{ $key }}" @selected(($filters['source'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
                <button type="submit" class="btn btn-outline"><i data-lucide="filter" aria-hidden="true"></i>تصفية</button>
                @if(! empty($filters['type']) || ! empty($filters['category']) || ! empty($filters['source']))<a href="{{ route('admin.simple-accounts.index', ['month' => $month]) }}" class="btn btn-ghost">مسح الفلتر</a>@endif
            </form>
            @if($rows->isEmpty())
                <x-ui.empty icon="notebook-pen" :title="empty($filters['type']) && empty($filters['category']) ? 'لسه مفيش حركات في الفترة دي' : 'لا توجد حركات مطابقة'" text="غيّر الفترة أو سجّل حركة جديدة."><button type="button" class="btn btn-primary" data-modal-open="simple-entry-modal">تسجيل حركة</button></x-ui.empty>
            @else
                <x-ui.table>
                    <thead><tr><th>التاريخ</th><th>الحركة</th><th>المصدر / الجهة</th><th>التفاصيل</th><th class="num">المبلغ / الفرق</th><th>تأثير الأرصدة</th><th>الإجراء</th></tr></thead>
                    <tbody>@foreach($rows as $entry)
                        <tr @class(['is-muted' => $entry->voided_at])>
                            <td data-label="التاريخ"><bdi>{{ $entry->occurred_on->format('Y/m/d') }}</bdi></td>
                            <td data-label="الحركة"><div><span class="badge tone-{{ $entry->voided_at ? 'neutral' : $typeTones[$entry->type] }}">{{ SimpleAccountEntry::TYPES[$entry->type] }}</span>@if($entry->category)<small class="cell-sub">{{ SimpleAccountEntry::CATEGORIES[$entry->category] }}</small>@endif</div></td>
                            <td data-label="المصدر / الجهة"><span class="badge tone-{{ $entry->independent_custody_entry_id && $entry->type !== 'custody_grant' ? 'info' : 'neutral' }}">{{ $entry->source_label }}</span>@if($entry->type === 'custody_grant')<small class="cell-sub">إلى عهدة {{ $entry->custodyEntry?->holder?->name }}</small>@elseif($entry->type === 'custody_return')<small class="cell-sub">إلى الخزنة الرئيسية</small>@endif @if($entry->is_legacy_custody)<small class="cell-sub" title="الحركة سُجّلت قبل الربط؛ رصيد الخزنة محفوظ كما كان">سابقة للربط · دون تأثير على الخزنة</small>@endif</td>
                            <td data-label="التفاصيل" @class(['simple-history-note', 'is-empty-note' => ! $entry->notes && $entry->type !== 'courier_adjustment'])><div>{{ $entry->notes ?: '—' }}@if($entry->type === 'courier_adjustment')<small class="cell-sub">من <x-ui.money :cents="$entry->balance_before_cents" /> إلى <x-ui.money :cents="$entry->balance_after_cents" /></small>@endif</div></td>
                            <td data-label="المبلغ / الفرق" class="num"><x-ui.money :cents="$entry->amount_cents" :signed="$entry->type === 'courier_adjustment'" /></td>
                            <td data-label="تأثير الأرصدة"><div class="simple-entry-effects">@if(! $entry->voided_at)@foreach(['الخزنة' => $entry->cashEffect(), 'العهدة' => $entry->custodyEffect(), 'الشحن' => $entry->courierEffect()] as $label => $effect)@if($effect)<span>{{ $label }} <x-ui.money :cents="$effect" :signed="true" :class="$effect > 0 ? 'amount-in' : 'amount-out'" /></span>@endif @endforeach @if(! $entry->cashEffect() && ! $entry->custodyEffect() && ! $entry->courierEffect())—@endif @else—@endif</div></td>
                            <td data-label="الإجراء" class="actions">@if($entry->voided_at)<span class="badge tone-neutral">ملغاة</span>@elseif(! $entry->independent_custody_entry_id || auth()->user()->can('independent_custody.manage'))<form method="post" action="{{ route('admin.simple-accounts.void', $entry) }}" data-confirm="إلغاء الحركة وتصحيح الأرصدة؟ ستظل ظاهرة في السجل.">@csrf<input type="hidden" name="view_month" value="{{ $month }}"><button type="submit" class="btn btn-ghost btn-sm" aria-label="إلغاء حركة رقم {{ $entry->id }}"><i data-lucide="undo-2" aria-hidden="true"></i>إلغاء</button></form>@endif</td>
                        </tr>
                    @endforeach</tbody>
                </x-ui.table>
                <div class="pagination-wrap">{{ $rows->links() }}</div>
            @endif
        </x-ui.panel>
        <details class="simple-start-note"><summary>أرصدة البداية · {{ $book->started_on->format('Y/m/d') }}</summary><dl><div><dt>الرصيد المتاح عند البداية</dt><dd><x-ui.money :cents="$book->opening_cash_cents" /></dd></div><div><dt>مستحق الشحن عند البداية</dt><dd><x-ui.money :cents="$book->opening_courier_cents" /></dd></div></dl></details>
    @endif
</div>
@endsection
@push('modals')
@if($book->started_on)
    <x-ui.modal id="simple-entry-modal" title="سجّل حركة جديدة" description="سجّل المبلغ وراجع الرصيد قبل الحفظ." :action="route('admin.simple-accounts.store')" submit="حفظ الحركة" icon="notebook-pen" class="simple-accounts simple-entry-dialog">
        <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'simple-entry-modal' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}">
        <input type="hidden" name="view_month" value="{{ $month }}">
        <div class="form-grid">
            <x-ui.select name="type" label="نوع الحركة" :options="$entryTypes" value="income" required id="simple-entry-type" />
            <x-ui.money-input name="amount" label="المبلغ" id="simple-amount" aria-describedby="simple-entry-help" autofocus />
            <x-ui.input name="occurred_on" type="date" label="تاريخ الحركة" :value="CairoDate::today()" :min="$book->started_on->toDateString()" :max="CairoDate::today()" required />
            <div class="field" data-depends="type" data-depends-value="expense"><label class="field__label" for="simple-category">تصنيف المصروف <span class="req" aria-hidden="true">*</span></label><select id="simple-category" name="category" required><option value="">اختار التصنيف</option>@foreach(SimpleAccountEntry::CATEGORIES as $category => $label)<option value="{{ $category }}" @selected(old('category') === $category)>{{ $label }}</option>@endforeach</select>@error('category')<span class="field__error">{{ $message }}</span>@enderror</div>
            <div class="field span-full" data-depends="type" data-depends-value="expense"><label class="field__label" for="simple-payment-source">المصروف من</label><select name="payment_source" id="simple-payment-source" required><option value="cash" @selected(old('payment_source', 'cash') === 'cash')>الخزنة الرئيسية</option>@foreach($custodyHolders as $holder)<option value="custody:{{ $holder->id }}" @selected(old('payment_source') === 'custody:'.$holder->id)>عهدة {{ $holder->name }} · {{ Money::number((int) ($holder->balance_cents ?? 0), true) }} ج.م</option>@endforeach</select>@error('payment_source')<span class="field__error">{{ $message }}</span>@enderror</div>
            <div data-simple-transfer-holder hidden><x-ui.select name="holder_id" id="simple-transfer-holder" label="صاحب العهدة" :options="$custodyHolders->pluck('name', 'id')" placeholder="اختار صاحب العهدة" :value="$custodyHolders->count() === 1 ? $custodyHolders->first()->id : ''" /></div>
            <div class="simple-entry-notes"><x-ui.input name="notes" label="التفاصيل (اختياري)" placeholder="وصف بسيط للحركة…" maxlength="1000" /></div>
        </div>
        <p class="simple-entry-help" id="simple-entry-help">الإيراد يزود الرصيد المتاح عندك.</p>
        <div class="simple-preview" aria-live="polite" aria-atomic="true" hidden><p>بعد حفظ الحركة</p><div><span>المتاح في الخزنة</span><strong data-preview-cash></strong></div><div data-preview-custody-row hidden><span>المتبقي مع الشخص</span><strong data-preview-custody></strong></div><div data-preview-courier-row hidden><span>عند شركة الشحن</span><strong data-preview-courier></strong></div><p class="simple-preview-error" data-preview-error hidden></p></div>
    </x-ui.modal>
    <x-ui.modal id="simple-courier-adjustment" title="تسوية رصيد شركة الشحن" description="اكتب إجمالي الرصيد الصحيح عند الشركة، وليس مبلغ الفرق." :action="route('admin.simple-accounts.adjust-courier')" submit="حفظ التسوية" icon="sliders-horizontal" class="simple-accounts">
        <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'simple-courier-adjustment' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}">
        <input type="hidden" name="expected_courier" value="{{ old('expected_courier', $summary['courier']) }}"><input type="hidden" name="view_month" value="{{ $month }}">
        <div class="simple-adjust-current"><span>المستحق المسجل حاليًا</span><x-ui.money :cents="$summary['courier']" /></div>
        <div class="form-grid form-grid--1"><x-ui.money-input name="target_balance" label="الرصيد الصحيح عند الشركة" :value="Money::number($summary['courier'])" id="courier-target" autofocus /><x-ui.input name="adjustment_notes" label="سبب التسوية (اختياري)" placeholder="مثال: خصم من الشركة أو تصحيح مراجعة…" maxlength="1000" /></div>
        <div class="simple-preview" aria-live="polite"><div><span>فرق التسوية</span><strong data-adjustment-difference>—</strong></div><p class="field__hint">التسوية تغيّر مستحق الشحن فقط؛ الرصيد المتاح والإيرادات والمصروفات كما هي.</p></div>
    </x-ui.modal>
@endif
@endpush
@section('quick-add')
    @if($book->started_on)
        @foreach($entryTypes as $type => $label)<a href="#simple-entry-modal" data-modal-open="simple-entry-modal" data-simple-choose="{{ $type }}"><span class="icon-tile tone-{{ $typeTones[$type] }}"><i data-lucide="{{ $typeIcons[$type] }}" aria-hidden="true"></i></span>{{ $label }}</a>@endforeach
    @else
        <a href="#simple-opening-form" data-modal-close><span class="icon-tile tone-primary"><i data-lucide="flag" aria-hidden="true"></i></span>تحديد رصيد البداية</a>
    @endif
@endsection
