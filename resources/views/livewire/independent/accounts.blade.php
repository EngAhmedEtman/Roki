@php
    use App\Models\SimpleAccountEntry;
    use App\Support\CairoDate;
    $types = array_diff_key(SimpleAccountEntry::TYPES, ['courier_adjustment' => true]);
    if (!auth()->user()->can('independent_custody.manage')) $types = array_diff_key($types, ['custody_grant' => true, 'custody_return' => true]);
    $periodLabel = $month === 'all' ? 'كل الفترات' : \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->locale('ar')->translatedFormat('F Y');
    $filterCount = (int)($month !== substr(CairoDate::today(),0,7)) + (int)($type !== '') + (int)($category !== '') + (int)($source !== '');
@endphp
<div class="iw-workspace" data-independent-page="accounts" data-simple-accounts data-cash="{{ $summary['cash'] }}" data-courier="{{ $summary['courier'] }}" x-data @independent-create.window="$wire.{{ $book->started_on ? 'openMovement' : 'openOpening' }}()">
    <x-independent.navigation active="accounts" />
    <header class="iw-header"><div><p class="iw-eyebrow">المتابعة المستقلة</p><h1>الحسابات المبسطة</h1><p>الخزنة، العهد، وفلوس شركة الشحن في نظرة واحدة.</p></div><div class="iw-header-actions">@if($book->started_on)<button class="btn btn-primary" type="button" wire:click="openMovement"><i data-lucide="plus" aria-hidden="true"></i>تسجيل حركة</button>@endif</div></header>
    @if($notice)<div class="iw-notice" role="status"><i data-lucide="circle-check" aria-hidden="true"></i>{{ $notice }}</div>@endif
    <div class="iw-balances">
        <section class="iw-balance iw-balance-primary"><span><i data-lucide="wallet" aria-hidden="true"></i>الخزنة الرئيسية</span><strong @class(['amount-out' => $summary['cash'] < 0]) data-current-cash><x-ui.money :cents="$summary['cash']" /></strong><small>{{ $summary['cash'] < 0 ? 'عجز مسجّل بالخزنة' : 'الرصيد المتاح حاليًا' }}</small></section>
        <section class="iw-balance"><span><i data-lucide="truck" aria-hidden="true"></i>عند شركة الشحن</span><strong data-current-courier><x-ui.money :cents="$summary['courier']" /></strong><small>@if($book->started_on)<button type="button" class="iw-text-button" wire:click="openAdjustment">تسوية الرصيد<i data-lucide="arrow-up-left" aria-hidden="true"></i></button>@else يضاف للخزنة عند التحصيل @endif</small></section>
        <section class="iw-balance"><span><i data-lucide="users" aria-hidden="true"></i>مع أصحاب العهد</span><strong data-total-custody><x-ui.money :cents="$summary['custody']" /></strong><small>@can('independent_custody.manage')<a href="{{ route('admin.independent-custody.index') }}" wire:navigate>متابعة العهد<i data-lucide="arrow-up-left" aria-hidden="true"></i></a>@else أرصدة العهد الحالية @endcan</small></section>
    </div>
    @if(!$book->started_on)
        <section class="iw-surface iw-start"><span class="iw-empty-icon"><i data-lucide="flag" aria-hidden="true"></i></span><h2>ابدأ برصيدك الحالي</h2><p>حدّد رصيد الخزنة ومستحق شركة الشحن مرة واحدة، وبعدها سجّل حركاتك.</p><button type="button" class="btn btn-primary" wire:click="openOpening">تحديد أرصدة البداية</button></section>
    @else
        <section class="iw-surface">
            <div class="iw-toolbar"><div><h2>سجل الحركات <span class="iw-count">{{ $rows->total() }}</span></h2><p>{{ $periodLabel }} · الأرصدة بالأعلى لكل الحركات</p></div><x-independent.filters :count="$filterCount">
                <x-independent.field label="الفترة" model="filterForm.month"><option value="all">كل الفترات</option>@foreach($months as $option)<option value="{{ $option }}">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $option)->locale('ar')->translatedFormat('F Y') }}</option>@endforeach</x-independent.field>
                <x-independent.field label="نوع الحركة" model="filterForm.type"><option value="">كل الحركات</option>@foreach(SimpleAccountEntry::TYPES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-independent.field>
                <x-independent.field label="المصدر" model="filterForm.source"><option value="">كل المصادر</option><option value="cash">الخزنة الرئيسية</option><option value="custody">العهد</option><option value="courier">شركة الشحن</option></x-independent.field>
                <x-independent.field label="تصنيف المصروف" model="filterForm.category"><option value="">كل التصنيفات</option>@foreach(SimpleAccountEntry::CATEGORIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-independent.field>
            </x-independent.filters></div>
            <div class="iw-period-strip"><span>إيرادات <strong><x-ui.money :cents="$period['income']" /></strong></span><span>مصروفات <strong><x-ui.money :cents="$period['expenses']" /></strong></span><span>تحصيل شحن <strong><x-ui.money :cents="$period['collected']" /></strong></span><details class="iw-breakdown"><summary>حسب التصنيف<i data-lucide="chevron-down" aria-hidden="true"></i></summary><dl>@foreach(SimpleAccountEntry::CATEGORIES as $key=>$label)<div><dt>{{ $label }}</dt><dd><x-ui.money :cents="(int)($period['categories'][$key]??0)" /></dd></div>@endforeach</dl></details></div>
            @if($rows->isEmpty())<div class="iw-empty"><i data-lucide="notebook-pen" aria-hidden="true"></i><h3>لسه مفيش حركات في الفترة دي</h3><p>غيّر التصفية أو سجّل حركة جديدة.</p><button type="button" class="btn btn-soft" wire:click="openMovement">تسجيل حركة</button></div>@else
            <div class="iw-table-wrap"><table class="iw-table"><thead><tr><th>التاريخ</th><th>الحركة</th><th>المصدر / الجهة</th><th>التفاصيل</th><th>المبلغ</th><th>تأثير الأرصدة</th><th></th></tr></thead><tbody>
            @foreach($rows as $entry)<tr wire:key="account-entry-{{ $entry->id }}" @class(['is-muted'=>$entry->voided_at]) data-entry-id="{{ $entry->id }}">
                <td data-label="التاريخ"><bdi>{{ $entry->occurred_on->format('d/m/Y') }}</bdi></td><td data-label="الحركة"><span class="iw-tag {{ $entry->type === 'expense' ? 'iw-tag-red' : ($entry->type === 'income' ? 'iw-tag-green' : 'iw-tag-purple') }}">{{ SimpleAccountEntry::TYPES[$entry->type] }}</span>@if($entry->category)<small>{{ SimpleAccountEntry::CATEGORIES[$entry->category] }}</small>@endif</td>
                <td data-label="المصدر / الجهة">{{ $entry->source_label }}@if($entry->type === 'custody_grant')<small>إلى عهدة {{ $entry->custodyEntry?->holder?->name }}</small>@elseif($entry->type === 'custody_return')<small>إلى الخزنة الرئيسية</small>@endif @if($entry->is_legacy_custody)<small>سابقة للربط · دون تأثير على الخزنة</small>@endif</td>
                <td data-label="التفاصيل" class="iw-note-cell">{{ $entry->notes ?: '—' }}@if($entry->type === 'courier_adjustment')<small>من <x-ui.money :cents="$entry->balance_before_cents" /> إلى <x-ui.money :cents="$entry->balance_after_cents" /></small>@endif</td><td data-label="المبلغ" class="iw-number"><x-ui.money :cents="$entry->amount_cents" /></td>
                <td data-label="تأثير الأرصدة"><div class="iw-effects">@if(!$entry->voided_at)@foreach(['الخزنة'=>$entry->cashEffect(),'العهدة'=>$entry->custodyEffect(),'الشحن'=>$entry->courierEffect()] as $label=>$effect)@if($effect)<span>{{ $label }} <x-ui.money :cents="$effect" :signed="true" :class="$effect < 0 ? 'amount-out' : 'amount-in'" /></span>@endif @endforeach @else<span class="iw-tag">ملغاة</span>@endif</div></td>
                <td class="iw-row-action">@if(!$entry->voided_at && (!$entry->independent_custody_entry_id || auth()->user()->can('independent_custody.manage')))<button type="button" class="btn btn-ghost btn-icon btn-sm" wire:click="voidEntry({{ $entry->id }})" wire:confirm="إلغاء الحركة وتصحيح الأرصدة؟" aria-label="إلغاء حركة رقم {{ $entry->id }}"><i data-lucide="undo-2" aria-hidden="true"></i></button>@endif</td>
            </tr>@endforeach</tbody></table></div><div class="pagination-wrap">{{ $rows->links() }}</div>@endif
        </section>
        <details class="iw-footnote"><summary>أرصدة البداية · {{ $book->started_on->format('d/m/Y') }}</summary><span>الخزنة <x-ui.money :cents="$book->opening_cash_cents" /> · شركة الشحن <x-ui.money :cents="$book->opening_courier_cents" /></span></details>
    @endif
    @if($modal === 'movement')
        <x-independent.modal title="سجّل حركة جديدة" modal-key="movement" description="اختار الحركة والمصدر، وراجع الرصيد قبل الحفظ." submit="حفظ الحركة">
            <div class="iw-fields">
                <x-independent.field label="نوع الحركة" model="form.type" :live="true">@foreach($types as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-independent.field>
                <x-independent.field label="المبلغ (ج.م)" model="form.amount" inputmode="decimal" placeholder="0.00" required autofocus />
                @if(($form['type']??'') === 'expense')<x-independent.field label="المصروف من" model="form.payment_source" :live="true" :span="true"><option value="cash">الخزنة الرئيسية</option>@foreach($custodyHolders as $holder)<option value="custody:{{ $holder->id }}">عهدة {{ $holder->name }} · {{ \App\Support\Money::number((int)$holder->balance_cents,true) }} ج.م</option>@endforeach</x-independent.field>@endif
                @if(str_starts_with($form['type']??'', 'custody_'))<x-independent.field label="صاحب العهدة" model="form.holder_id" :span="true" required><option value="">اختار الشخص</option>@foreach($custodyHolders as $holder)<option value="{{ $holder->id }}">{{ $holder->name }}</option>@endforeach</x-independent.field>@endif
                <x-independent.field label="تاريخ الحركة" model="form.occurred_on" type="date" :min="$book->started_on?->toDateString()" :max="CairoDate::today()" required />
                @if(($form['type']??'') === 'expense')<x-independent.field label="تصنيف المصروف" model="form.category" required>@foreach(SimpleAccountEntry::CATEGORIES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-independent.field>@endif
                <x-independent.field label="التفاصيل (اختياري)" model="form.notes" :span="true" maxlength="1000" placeholder="وصف مختصر للحركة" />
            </div>
            <p class="iw-help">رصيد الخزنة الحالي: <strong><x-ui.money :cents="$summary['cash']" /></strong> · يُسمح بتسجيل رصيد سالب.</p>
        </x-independent.modal>
    @elseif($modal === 'opening')
        <x-independent.modal title="أرصدة البداية" modal-key="opening" description="نقطة البداية للحركات الجديدة، تُحفظ مرة واحدة." submit="حفظ وبدء التسجيل"><div class="iw-fields"><x-independent.field label="معاك كام حاليًا؟" model="form.opening_cash" inputmode="decimal" required /><x-independent.field label="ليك كام عند شركة الشحن؟" model="form.opening_courier" inputmode="decimal" required /><x-independent.field label="تاريخ البداية" model="form.started_on" type="date" :max="CairoDate::today()" required :span="true" /></div></x-independent.modal>
    @elseif($modal === 'adjustment')
        <x-independent.modal title="تسوية رصيد شركة الشحن" modal-key="adjustment" description="اكتب إجمالي الرصيد الصحيح عند الشركة، وليس مبلغ الفرق." submit="حفظ التسوية"><div class="iw-fields"><x-independent.field label="الرصيد الصحيح (ج.م)" model="form.target_balance" inputmode="decimal" :span="true" required autofocus /><x-independent.field label="سبب التسوية (اختياري)" model="form.adjustment_notes" :span="true" maxlength="1000" /></div><p class="iw-help">التسوية تغيّر مستحق الشحن فقط، ورصيد الخزنة كما هو.</p></x-independent.modal>
    @endif
</div>
