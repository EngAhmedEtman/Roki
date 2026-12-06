@extends('layouts.admin')
@section('title', 'الحسابات المبسطة')
@php
    use App\Models\SimpleAccountEntry;
    use App\Support\CairoDate;
    use Illuminate\Support\Str;
    $selectedType = old('type', 'income');
    $typeIcons = ['income' => 'plus', 'expense' => 'minus', 'courier_due' => 'truck', 'courier_collection' => 'hand-coins'];
    $typeTones = ['income' => 'success', 'expense' => 'danger', 'courier_due' => 'warning', 'courier_collection' => 'primary'];
@endphp
@section('content')
<div class="simple-accounts" data-simple-accounts data-cash="{{ $summary['cash'] }}" data-courier="{{ $summary['courier'] }}">
    <x-ui.page-header title="الحسابات المبسطة" description="إيراداتك، مصروفاتك، والفلوس اللي ليك عند شركة الشحن. كل شيء في صفحة واحدة.">
        <span class="badge tone-primary"><i data-lucide="notebook-pen" aria-hidden="true"></i>سجل مستقل</span>
    </x-ui.page-header>

    <div class="simple-balances">
        <section class="simple-balance simple-balance--cash" aria-labelledby="cash-label">
            <div class="simple-balance__head"><span id="cash-label">الرصيد المتاح · معاك دلوقتي</span><span class="icon-tile tone-primary"><i data-lucide="wallet" aria-hidden="true"></i></span></div>
            <p class="simple-balance__number @if($summary['cash'] < 0) amount-out @endif" data-current-cash><x-ui.money :cents="$summary['cash']" /></p>
            <p class="simple-balance__hint">رصيد البداية + الإيرادات + تحصيل الشحن − المصروفات</p>
        </section>
        <section class="simple-balance" aria-labelledby="courier-label">
            <div class="simple-balance__head"><span id="courier-label">ليك عند شركة الشحن</span><span class="icon-tile tone-warning"><i data-lucide="truck" aria-hidden="true"></i></span></div>
            <p class="simple-balance__number" data-current-courier><x-ui.money :cents="$summary['courier']" /></p>
            <p class="simple-balance__hint">المبلغ ده يُضاف لرصيدك المتاح وقت التحصيل فقط.</p>
        </section>
    </div>

    @if(! $book->started_on)
        <x-ui.panel title="ابدأ برصيدك الحالي" description="اكتب الأرقام اللي هتبدأ منها، حتى لو صفر. بتتسجل مرة واحدة." icon="flag" class="simple-opening">
            <form method="post" action="{{ route('admin.simple-accounts.open') }}" id="simple-opening-form" data-confirm="تأكيد أرصدة البداية؟ سيتم اعتمادها كنقطة بداية للحركات الجديدة.">
                @csrf
                <div class="form-grid form-grid--3">
                    <x-ui.money-input name="opening_cash" label="معاك كام حاليًا؟" :value="'0'" hint="إجمالي الفلوس المتاحة معاك الآن." />
                    <x-ui.money-input name="opening_courier" label="ليك كام عند شركة الشحن؟" :value="'0'" hint="المستحق اللي لسه ما استلمتوش." />
                    <x-ui.input name="started_on" type="date" label="تاريخ البداية" :value="CairoDate::today()" :max="CairoDate::today()" required />
                </div>
                <div class="simple-form-footer"><p>الحركات الجديدة هتتحسب على الأرقام دي.</p><button type="submit" class="btn btn-primary"><i data-lucide="check" aria-hidden="true"></i>حفظ وبدء التسجيل</button></div>
            </form>
        </x-ui.panel>
    @else
        <div class="simple-totals" aria-label="إجمالي الحركات منذ البداية">
            <div><span class="simple-total-label"><i data-lucide="trending-up" aria-hidden="true"></i>الإيرادات</span><x-ui.money :cents="$summary['income']" /></div>
            <div><span class="simple-total-label"><i data-lucide="receipt" aria-hidden="true"></i>المصروفات</span><x-ui.money :cents="$summary['expenses']" /></div>
            <div><span class="simple-total-label"><i data-lucide="hand-coins" aria-hidden="true"></i>تم تحصيله من الشحن</span><x-ui.money :cents="$summary['collected']" /></div>
        </div>

        <div class="simple-workspace">
            <x-ui.panel title="سجّل حركة جديدة" description="اختار نوع الحركة واكتب المبلغ." icon="notebook-pen">
                <form method="post" action="{{ route('admin.simple-accounts.store') }}" id="simple-entry-form">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) Str::uuid()) }}">
                    <fieldset class="simple-types">
                        <legend class="field__label">نوع الحركة</legend>
                        <div class="simple-types__grid">
                            @foreach(SimpleAccountEntry::TYPES as $type => $label)
                                <label class="simple-type">
                                    <input type="radio" name="type" value="{{ $type }}" @checked($selectedType === $type) required>
                                    <span><i data-lucide="{{ $typeIcons[$type] }}" aria-hidden="true"></i>{{ $type === 'courier_due' ? 'إضافة مستحق شحن' : $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('type')<span class="field__error">{{ $message }}</span>@enderror
                    </fieldset>
                    <p class="simple-entry-help" id="simple-entry-help">الإيراد يزود الرصيد المتاح عندك.</p>
                    <div class="form-grid">
                        <x-ui.money-input name="amount" label="المبلغ" id="simple-amount" aria-describedby="simple-entry-help" />
                        <x-ui.input name="occurred_on" type="date" label="تاريخ الحركة" :value="CairoDate::today()" :min="$book->started_on->toDateString()" :max="CairoDate::today()" required />
                        <div class="field span-full" data-depends="type" data-depends-value="expense" @if($selectedType !== 'expense') hidden @endif>
                            <label class="field__label" for="simple-category">تصنيف المصروف <span class="req" aria-hidden="true">*</span></label>
                            <select id="simple-category" name="category" required @disabled($selectedType !== 'expense') @error('category') aria-invalid="true" @enderror aria-describedby="simple-category-hint">
                                <option value="">اختار التصنيف</option>
                                @foreach(SimpleAccountEntry::CATEGORIES as $category => $label)<option value="{{ $category }}" @selected(old('category') === $category)>{{ $label }}</option>@endforeach
                            </select>
                            <span class="field__hint" id="simple-category-hint">تنفيذ الأوردرات يشمل الشوكولاتة والطباعة والخامات والتغليف.</span>
                            @error('category')<span class="field__error">{{ $message }}</span>@enderror
                        </div>
                        <x-ui.input name="notes" label="التفاصيل (اختياري)" placeholder="مثال: إعلان فيسبوك، إيجار، شوكولاتة أو طباعة…" maxlength="1000" :span="true" />
                    </div>
                    <div class="simple-preview" aria-live="polite" aria-atomic="true" hidden>
                        <p>بعد حفظ الحركة</p>
                        <div><span>الرصيد المتاح</span><strong data-preview-cash></strong></div>
                        <div data-preview-courier-row hidden><span>عند شركة الشحن</span><strong data-preview-courier></strong></div>
                        <p class="field__error" data-preview-error hidden></p>
                    </div>
                    <div class="simple-form-footer"><p>الحفظ يحدّث الأرصدة مباشرة.</p><button type="submit" class="btn btn-primary" id="simple-save"><i data-lucide="check" aria-hidden="true"></i>حفظ الحركة</button></div>
                </form>
            </x-ui.panel>

            <div class="simple-side">
                <x-ui.panel title="مصروفاتك حسب التصنيف" description="الإجمالي منذ البداية" icon="receipt" tone="danger">
                    <dl class="simple-categories">
                        @foreach(SimpleAccountEntry::CATEGORIES as $category => $label)
                            <div><dt>{{ $label }}</dt><dd><x-ui.money :cents="(int) ($summary['categories'][$category] ?? 0)" /></dd></div>
                        @endforeach
                        <div class="simple-categories__total"><dt>إجمالي المصروفات</dt><dd><x-ui.money :cents="$summary['expenses']" /></dd></div>
                    </dl>
                </x-ui.panel>
                <div class="simple-start-note">
                    <span class="simple-total-label"><i data-lucide="flag" aria-hidden="true"></i>بدأت يوم {{ $book->started_on->format('Y/m/d') }}</span>
                    <dl><div><dt>الرصيد المتاح عند البداية</dt><dd><x-ui.money :cents="$book->opening_cash_cents" /></dd></div><div><dt>مستحق الشحن عند البداية</dt><dd><x-ui.money :cents="$book->opening_courier_cents" /></dd></div></dl>
                </div>
            </div>
        </div>

        <x-ui.panel title="سجل الحركات" description="الحركات الملغاة تظل ظاهرة للمراجعة ولا تدخل في الأرصدة." icon="history" :flush="true" class="simple-history">
            <form method="get" action="{{ route('admin.simple-accounts.index') }}" class="simple-history-filters">
                <div class="field"><label class="field__label" for="filter-type">نوع الحركة</label><select name="type" id="filter-type"><option value="">كل الحركات</option>@foreach(SimpleAccountEntry::TYPES as $type => $label)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label class="field__label" for="filter-category">تصنيف المصروف</label><select name="category" id="filter-category"><option value="">كل التصنيفات</option>@foreach(SimpleAccountEntry::CATEGORIES as $category => $label)<option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $label }}</option>@endforeach</select></div>
                <button type="submit" class="btn btn-outline"><i data-lucide="filter" aria-hidden="true"></i>عرض</button>
                @if(array_filter($filters))<a href="{{ route('admin.simple-accounts.index') }}" class="btn btn-ghost">مسح الفلتر</a>@endif
            </form>
            @if($rows->isEmpty())
                <x-ui.empty icon="notebook-pen" :title="array_filter($filters) ? 'لا توجد حركات مطابقة' : 'لسه مفيش حركات'" :text="array_filter($filters) ? 'جرّب تغيير الفلتر لعرض باقي الحركات.' : 'سجّل أول إيراد أو مصروف أو حركة شحن من النموذج بالأعلى.'" />
            @else
                <x-ui.table>
                    <thead><tr><th>التاريخ</th><th>الحركة</th><th>التفاصيل</th><th class="num">المبلغ</th><th class="num">تأثير الرصيد</th><th class="num">تأثير مستحق الشحن</th><th>الإجراء</th></tr></thead>
                    <tbody>
                    @foreach($rows as $entry)
                        <tr @class(['is-muted' => $entry->voided_at])>
                            <td data-label="التاريخ"><bdi>{{ $entry->occurred_on->format('Y/m/d') }}</bdi></td>
                            <td data-label="الحركة"><span class="badge tone-{{ $entry->voided_at ? 'neutral' : $typeTones[$entry->type] }}">{{ SimpleAccountEntry::TYPES[$entry->type] }}</span>@if($entry->category)<small class="cell-sub">{{ SimpleAccountEntry::CATEGORIES[$entry->category] }}</small>@endif</td>
                            <td data-label="التفاصيل" class="simple-history-note">{{ $entry->notes ?: '—' }}</td>
                            <td data-label="المبلغ" class="num"><x-ui.money :cents="$entry->amount_cents" /></td>
                            <td data-label="تأثير الرصيد" class="num">@if(! $entry->voided_at && $entry->cashEffect())<x-ui.money :cents="$entry->cashEffect()" :signed="true" :class="$entry->cashEffect() > 0 ? 'amount-in' : 'amount-out'" />@else<span aria-label="لا تأثير">—</span>@endif</td>
                            <td data-label="تأثير مستحق الشحن" class="num">@if(! $entry->voided_at && $entry->courierEffect())<x-ui.money :cents="$entry->courierEffect()" :signed="true" />@else<span aria-label="لا تأثير">—</span>@endif</td>
                            <td data-label="الإجراء" class="actions">@if($entry->voided_at)<span class="badge tone-neutral">ملغاة</span>@else<form method="post" action="{{ route('admin.simple-accounts.void', $entry) }}" data-confirm="إلغاء الحركة بقيمة {{ \App\Support\Money::number($entry->amount_cents, true) }} ج.م؟ سيتم تصحيح الأرصدة وإبقاء الحركة في السجل.">@csrf<button type="submit" class="btn btn-ghost btn-sm" aria-label="إلغاء حركة رقم {{ $entry->id }}"><i data-lucide="undo-2" aria-hidden="true"></i>إلغاء</button></form>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </x-ui.table>
                <div class="pagination-wrap">{{ $rows->links() }}</div>
            @endif
        </x-ui.panel>
    @endif
</div>
@endsection
@section('quick-add')
    @if($book->started_on)
        @foreach(SimpleAccountEntry::TYPES as $type => $label)
            <a href="#simple-entry-form" data-simple-choose="{{ $type }}" data-modal-close><span class="icon-tile tone-{{ $typeTones[$type] }}"><i data-lucide="{{ $typeIcons[$type] }}" aria-hidden="true"></i></span>{{ $type === 'courier_due' ? 'إضافة مستحق شحن' : $label }}</a>
        @endforeach
    @else
        <a href="#simple-opening-form" data-modal-close><span class="icon-tile tone-primary"><i data-lucide="flag" aria-hidden="true"></i></span>تحديد رصيد البداية</a>
    @endif
@endsection
