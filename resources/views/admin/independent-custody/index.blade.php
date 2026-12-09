@extends('layouts.admin')
@section('title', 'العهد المستقلة')
@php
    use App\Models\IndependentCustodyEntry;
    use App\Support\CairoDate;
    use Illuminate\Support\Str;
    $selected = $choices->firstWhere('id', (int) ($filters['holder'] ?? 0));
    $defaultHolder = $selected?->id ?? ($choices->count() === 1 ? $choices->first()->id : '');
    $holderOptions = $choices->pluck('name', 'id');
    $balances = $choices->mapWithKeys(fn ($holder) => [$holder->id => (int) ($holder->balance_cents ?? 0)])->all();
    $types = array_diff_key(IndependentCustodyEntry::TYPES, ['opening' => true]);
    $month = $filters['month'];
    $canMove = $book->started_on && auth()->user()->can('simple_accounts.manage');
    $period = $month === 'all' ? 'كل الفترات' : \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->locale('ar')->translatedFormat('F Y');
@endphp
@section('content')
<div class="simple-accounts independent-custody" data-independent-custody data-custody-balances="{{ json_encode($balances) }}" data-cash="{{ $cash ?? '' }}">
    <x-ui.page-header title="العهد المستقلة" description="مين استلم كام، صرف كام، ورجّع كام — والمتبقي مع كل شخص.">
        <button type="button" class="btn btn-outline" data-modal-open="custody-holder-modal"><i data-lucide="user-plus" aria-hidden="true"></i>شخص جديد</button>
        @if($choices->isNotEmpty() && $canMove)<button type="button" class="btn btn-primary" data-modal-open="custody-entry-modal"><i data-lucide="plus" aria-hidden="true"></i>تسجيل حركة</button>@endif
    </x-ui.page-header>
    <div class="simple-custody-strip"><span>التسليم من الخزنة · المصروف من عهدة الشخص · الإرجاع للخزنة</span>@can('simple_accounts.manage')<a href="{{ route('admin.simple-accounts.index') }}">الخزنة الرئيسية <strong><x-ui.money :cents="$cash" /></strong><i data-lucide="arrow-left" aria-hidden="true"></i></a>@endcan</div>
    @if(! $book->started_on && auth()->user()->can('simple_accounts.manage'))<p class="independent-note">ابدأ بأرصدة الخزنة في <a href="{{ route('admin.simple-accounts.index') }}">الحسابات المبسطة</a> لتسجيل تسليم أو مصروف أو إرجاع.</p>@endif
    @if($choices->isNotEmpty())
        <form method="get" action="{{ route('admin.independent-custody.index') }}" class="simple-history-filters custody-period-filter">
            <x-ui.select name="holder" label="صاحب العهدة" :options="$holderOptions" placeholder="كل الأشخاص" :value="$filters['holder'] ?? ''" />
            <div class="field"><label class="field__label" for="custody-month">الفترة</label><select id="custody-month" name="month"><option value="all" @selected($month === 'all')>كل الفترات</option>@foreach($months as $option)<option value="{{ $option }}" @selected($month === $option)>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $option)->locale('ar')->translatedFormat('F Y') }}</option>@endforeach</select></div>
            <button type="submit" class="btn btn-outline">عرض</button>
            @if($selected)<a class="btn btn-ghost" href="{{ route('admin.independent-custody.index', ['month' => $month]) }}">كل الأشخاص</a>@endif
        </form>
        <div class="custody-metrics">
            <x-ui.metric :label="$selected ? 'المتبقي مع '.$selected->name : 'المتبقي مع كل الأشخاص'" :cents="$summary['balance']" hint="الرصيد الحالي · كل الحركات" icon="wallet" tone="primary" />
            <x-ui.metric label="تم تسليمه" :cents="$summary['granted']" :hint="$period" icon="arrow-down-left" />
            <x-ui.metric label="مصروفات العهدة" :cents="$summary['expenses']" :hint="$period" icon="receipt" tone="danger" />
            <x-ui.metric label="مبالغ مرتجعة" :cents="$summary['returned']" :hint="$period" icon="undo-2" tone="info" />
        </div>
    @endif
    <x-ui.panel title="أصحاب العهد" description="الأرصدة الحالية لكل شخص، بصرف النظر عن فلتر الشهر." icon="users" :flush="true">
        @if($holders->isEmpty())<x-ui.empty icon="hand-coins" title="ابدأ بإضافة صاحب العهدة" text="اكتب اسمه والمبلغ الموجود معاه حاليًا، حتى لو صفر."><button type="button" class="btn btn-primary" data-modal-open="custody-holder-modal">شخص جديد</button></x-ui.empty>@else
        <x-ui.table><thead><tr><th>الشخص</th><th class="num">المتبقي معاه</th><th>تسجيل حركة</th><th>بيانات الشخص</th></tr></thead><tbody>
        @foreach($holders as $holder)<tr data-custody-holder="{{ $holder->id }}">
            <td data-label="الشخص"><a class="cell-title" href="{{ route('admin.independent-custody.index', ['holder' => $holder->id, 'month' => $month]) }}">{{ $holder->name }}</a></td>
            <td data-label="المتبقي معاه" class="num"><x-ui.money :cents="(int) ($holder->balance_cents ?? 0)" /></td>
            <td data-label="تسجيل حركة"><div class="manual-stock-actions">@if($canMove)@foreach($types as $type => $label)<button type="button" class="btn {{ $type === 'expense' ? 'btn-soft' : 'btn-outline' }} btn-sm" data-modal-open="custody-entry-modal" data-fill="{{ json_encode(['holder_id' => $holder->id, 'type' => $type]) }}">{{ $label }}</button>@endforeach @endif</div></td>
            <td data-label="بيانات الشخص" class="actions"><button type="button" class="btn btn-ghost btn-icon" data-modal-open="custody-holder-modal" data-action="{{ route('admin.independent-custody.holders.update', $holder) }}" data-title="تعديل اسم صاحب العهدة" data-fill="{{ json_encode(['name' => $holder->name, 'editing' => '1']) }}" aria-label="تعديل اسم {{ $holder->name }}"><i data-lucide="pencil" aria-hidden="true"></i></button></td>
        </tr>@endforeach
        </tbody></x-ui.table><div class="pagination-wrap">{{ $holders->links() }}</div>
        @endif
    </x-ui.panel>
    @if($choices->isNotEmpty())
    <x-ui.panel title="سجل العهدة" :description="($selected?->name ?? 'كل الأشخاص').' · '.$period" icon="history" :flush="true" class="simple-history">
        <form method="get" action="{{ route('admin.independent-custody.index') }}" class="simple-history-filters"><input type="hidden" name="holder" value="{{ $filters['holder'] ?? '' }}"><input type="hidden" name="month" value="{{ $month }}">
            <x-ui.select name="type" label="نوع الحركة" :options="IndependentCustodyEntry::TYPES" placeholder="كل الحركات" :value="$filters['type'] ?? ''" />
            <x-ui.select name="category" label="تصنيف المصروف" :options="IndependentCustodyEntry::CATEGORIES" placeholder="كل التصنيفات" :value="$filters['category'] ?? ''" />
            <button type="submit" class="btn btn-outline">تصفية</button>
        </form>
        @if($rows->isEmpty())<x-ui.empty title="لا توجد حركات في الفترة دي" text="غيّر الفلتر أو سجّل حركة جديدة." />@else
        <x-ui.table><thead><tr><th>التاريخ</th><th>الشخص</th><th>الحركة</th><th>المصدر / الجهة</th><th>التفاصيل</th><th class="num">تأثير العهدة</th><th>الإجراء</th></tr></thead><tbody>
            @foreach($rows as $entry)<tr @class(['is-muted' => $entry->voided_at])>
                <td data-label="التاريخ"><bdi>{{ $entry->occurred_on->format('Y/m/d') }}</bdi></td><td data-label="الشخص">{{ $entry->holder->name }}</td>
                <td data-label="الحركة"><div><span class="badge tone-{{ $entry->voided_at ? 'neutral' : ($entry->type === 'expense' ? 'danger' : ($entry->type === 'return' ? 'info' : 'success')) }}">{{ IndependentCustodyEntry::TYPES[$entry->type] }}</span>@if($entry->category)<small class="cell-sub">{{ IndependentCustodyEntry::CATEGORIES[$entry->category] }}</small>@endif</div></td>
                <td data-label="المصدر / الجهة">{{ in_array($entry->type, ['opening', 'grant']) ? 'الخزنة الرئيسية' : 'عهدة '.$entry->holder->name }}@if(in_array($entry->type, ['opening', 'grant']))<small class="cell-sub">إلى عهدة {{ $entry->holder->name }}</small>@elseif($entry->type === 'return')<small class="cell-sub">إلى الخزنة الرئيسية</small>@endif @if($entry->accountEntry?->is_legacy_custody)<small class="cell-sub">سابقة للربط · دون تأثير على الخزنة</small>@endif</td>
                <td data-label="التفاصيل" @class(['simple-history-note', 'is-empty-note' => ! $entry->notes])>{{ $entry->notes ?: '—' }}</td>
                <td data-label="تأثير العهدة" class="num"><x-ui.money :cents="$entry->effect()" :signed="true" /></td>
                <td data-label="الإجراء" class="actions">@if($entry->voided_at)<span class="badge tone-neutral">ملغاة</span>@elseif($canMove)<form method="post" action="{{ route('admin.independent-custody.void', $entry) }}" data-confirm="إلغاء الحركة وتصحيح رصيد العهدة والخزنة؟">@csrf<input type="hidden" name="view_month" value="{{ $month }}"><button type="submit" class="btn btn-ghost btn-sm" aria-label="إلغاء حركة عهدة رقم {{ $entry->id }}">إلغاء</button></form>@endif</td>
            </tr>@endforeach
        </tbody></x-ui.table><div class="pagination-wrap">{{ $rows->links() }}</div>
        @endif
    </x-ui.panel>
    @endif
</div>
@endsection
@push('modals')
<x-ui.modal id="custody-holder-modal" title="صاحب عهدة جديد" description="أضف الشخص وسلّمه أول عهدة، أو اكتب صفرًا لإضافته فقط." :action="route('admin.independent-custody.holders.store')" submit="حفظ" icon="user-plus" class="simple-accounts">
    <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'custody-holder-modal' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}"><input type="hidden" name="editing" value="{{ old('editing', '0') }}"><input type="hidden" name="view_month" value="{{ $month }}">
    <div class="form-grid"><x-ui.input name="name" label="اسم صاحب العهدة" required maxlength="160" :span="true" autofocus /><div data-depends="editing" data-depends-value="0">@if($canMove)<x-ui.money-input name="opening_amount" label="تسليم أول من الخزنة (اختياري)" value="0" />@else<input type="hidden" name="opening_amount" value="0">@endif</div><div data-depends="editing" data-depends-value="0"><x-ui.input name="opened_on" label="تاريخ البداية" type="date" :value="CairoDate::today()" :max="CairoDate::today()" required /></div></div>
    @if($canMove)<p class="field__hint">المبلغ الأول يُخصم من الخزنة ويُضاف لعهدة الشخص.</p>@endif
</x-ui.modal>
@if($choices->isNotEmpty() && $canMove)
<x-ui.modal id="custody-entry-modal" title="تسجيل حركة عهدة" description="تسليم، مصروف، أو إرجاع مبلغ." :action="route('admin.independent-custody.store')" submit="حفظ الحركة" icon="hand-coins" class="simple-accounts">
    <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'custody-entry-modal' ? old('idempotency_key', (string) Str::uuid()) : (string) Str::uuid() }}"><input type="hidden" name="view_month" value="{{ $month }}">
    <div class="form-grid">
        <x-ui.select name="holder_id" label="صاحب العهدة" :options="$holderOptions" placeholder="اختار الشخص" :value="$defaultHolder" required :span="true" id="custody-entry-holder" />
        <x-ui.select name="type" label="نوع الحركة" :options="$types" value="expense" required id="custody-entry-type" />
        <x-ui.money-input name="amount" label="المبلغ" id="custody-entry-amount" autofocus />
        <x-ui.input name="occurred_on" label="تاريخ الحركة" type="date" :value="CairoDate::today()" :max="CairoDate::today()" required />
        <div data-depends="type" data-depends-value="expense"><x-ui.select name="category" label="تصنيف المصروف" :options="IndependentCustodyEntry::CATEGORIES" placeholder="اختار التصنيف" required /></div>
        <div class="simple-entry-notes"><x-ui.input name="notes" label="التفاصيل (اختياري)" maxlength="1000" placeholder="مثال: طباعة، إعلانات، رجوع المتبقي…" /></div>
    </div>
    <div class="simple-preview" aria-live="polite"><div><span>المتبقي حاليًا</span><strong data-custody-before>—</strong></div><div><span>العهدة بعد الحركة</span><strong data-custody-after>—</strong></div><div><span>الخزنة بعد الحركة</span><strong data-custody-cash>—</strong></div><p class="simple-preview-error" data-custody-error hidden></p></div>
</x-ui.modal>
@endif
@endpush
@section('quick-add')
    <a href="#custody-holder-modal" data-modal-open="custody-holder-modal"><span class="icon-tile"><i data-lucide="user-plus" aria-hidden="true"></i></span>شخص جديد</a>
    @if($choices->isNotEmpty() && $canMove)<a href="#custody-entry-modal" data-modal-open="custody-entry-modal"><span class="icon-tile"><i data-lucide="hand-coins" aria-hidden="true"></i></span>حركة عهدة</a>@endif
@endsection
