@extends('layouts.admin')
@section('title', 'الشركاء')
@section('content')
    <x-ui.page-header title="الشركاء" description="مساهمات كل شريك ومسحوباته وما دفعه من جيبه — والتسوية بينكم محسوبة تلقائياً.">
        @can('partners.manage')
            <button type="button" class="btn btn-ghost" data-modal-open="partners-form"><i data-lucide="settings-2"></i>بيانات الشراكة</button>
            <button type="button" class="btn btn-outline" data-modal-open="tx-partner-withdrawal"><i data-lucide="wallet"></i>سحب</button>
            <button type="button" class="btn btn-primary" data-modal-open="tx-partner-contribution"><i data-lucide="plus"></i>مساهمة</button>
        @endcan
    </x-ui.page-header>

    @if($settlement && $settlement['amount_cents'] > 0)
        <div class="callout tone-info mb-4 row-between flex-wrap">
            <div><strong>التسوية الحالية:</strong> {{ $settlement['payer']->name }} يدفع لـ {{ $settlement['receiver']->name }} <x-ui.money :cents="$settlement['amount_cents']" /> عشان تتساووا حسب النسب.</div>
            @can('partners.manage')
                <button type="button" class="btn btn-soft btn-sm" data-modal-open="tx-partner-settlement" data-fill="{{ json_encode(['partner_id' => $settlement['payer']->id, 'counter_partner_id' => $settlement['receiver']->id, 'amount' => \App\Support\Money::number($settlement['amount_cents'])]) }}"><i data-lucide="handshake"></i>سجّل التسوية</button>
            @endcan
        </div>
    @elseif($settlement)
        <div class="callout tone-success mb-4"><strong>متساويين.</strong> مفيش فرق بين الشريكين حالياً.</div>
    @endif

    <div class="grid grid-2">
        @forelse($partners as $partner)
            @php $position = $balances->partnerPosition($partner); @endphp
            <x-ui.panel :title="$partner->name" :description="'النسبة '.rtrim(rtrim(number_format($partner->share_bp / 100, 2), '0'), '.').'%'" icon="user-round" :tone="$loop->first ? 'primary' : 'violet'">
                <x-slot:actions>
                    @can('partners.manage')
                        <details class="menu">
                            <summary class="btn btn-ghost btn-sm"><i data-lucide="plus"></i>عملية</summary>
                            <div class="menu__list">
                                <button type="button" data-modal-open="tx-partner-contribution" data-fill="{{ json_encode(['partner_id' => $partner->id]) }}"><i data-lucide="piggy-bank"></i>مساهمة</button>
                                <button type="button" data-modal-open="tx-partner-withdrawal" data-fill="{{ json_encode(['partner_id' => $partner->id]) }}"><i data-lucide="wallet"></i>سحب</button>
                                <button type="button" data-modal-open="tx-partner-paid-expense" data-fill="{{ json_encode(['partner_id' => $partner->id]) }}"><i data-lucide="hand-coins"></i>مصروف من جيبه</button>
                                <button type="button" data-modal-open="tx-partner-settlement" data-fill="{{ json_encode(['partner_id' => $partner->id]) }}"><i data-lucide="handshake"></i>دفع تسوية للشريك</button>
                            </div>
                        </details>
                    @endcan
                </x-slot:actions>
                <dl class="kv">
                    <div><dt>المساهمات</dt><dd><x-ui.money :cents="$position['contributions']" /></dd></div>
                    <div><dt>دفعه من جيبه</dt><dd><x-ui.money :cents="$position['expenses']" /></dd></div>
                    <div><dt>المسحوبات</dt><dd class="text-danger"><x-ui.money :cents="$position['withdrawals']" /></dd></div>
                    <div><dt>تسويات (دفع − استلم)</dt><dd><x-ui.money :cents="$position['settlements_paid'] - $position['settlements_received']" /></dd></div>
                </dl>
                <div class="row-between mt-4 pt-3 border-t border-slate-100">
                    <span class="font-bold text-slate-600">صافي الحساب</span>
                    <span class="text-lg font-bold"><x-ui.money :cents="$position['net']" /></span>
                </div>
                @can('reports.profit')
                    @php $monthlyProfit = app(\App\Services\Reports\ReportService::class)->monthly(substr(\App\Support\CairoDate::today(), 0, 7))['summary']['صافي الربح'] ?? 0; @endphp
                    <p class="text-xs text-slate-500 mt-2">نصيبه من ربح الشهر الحالي (للمتابعة فقط): <x-ui.money :cents="\App\Support\Money::divide($monthlyProfit * $partner->share_bp, 10000)" /></p>
                @endcan
            </x-ui.panel>
        @empty
            <x-ui.panel class="span-full"><x-ui.empty title="لم يتم إدخال الشركاء" text="ادخل أسماء الشريكين ونسبة كل واحد.">@can('partners.manage')<button type="button" class="btn btn-primary" data-modal-open="partners-form">بيانات الشراكة</button>@endcan</x-ui.empty></x-ui.panel>
        @endforelse
    </div>

    <x-ui.panel title="حركات الشركاء" flush>
        @include('admin.finance.ledger-table')
    </x-ui.panel>
@endsection
@push('modals')
    @can('partners.manage')
        <x-ui.transaction-form type="partner_contribution" />
        <x-ui.transaction-form type="partner_withdrawal" />
        <x-ui.transaction-form type="partner_paid_expense" description="المبلغ بيتحسب للشريك في التسوية، ومش بيخرج من أي حساب للشركة." />
        <x-ui.transaction-form type="partner_settlement" description="فلوس اتدفعت من شريك للتاني مباشرة لتسوية الفرق." />
        <x-ui.modal id="partners-form" title="بيانات الشراكة" icon="users" :action="route('admin.partners.store')" submit="حفظ">
            <div class="form-grid">
                @for($i = 0; $i < 2; $i++)
                    @php $p = $partners[$i] ?? null; @endphp
                    <input type="hidden" name="partners[{{ $i }}][id]" value="{{ $p?->id }}">
                    <x-ui.input :name="'partners['.$i.'][name]'" :label="'اسم الشريك '.($i + 1)" :value="$p?->name" required />
                    <x-ui.select :name="'partners['.$i.'][share_bp]'" label="النسبة" :options="['5000' => '50%', '6000' => '60%', '4000' => '40%', '7000' => '70%', '3000' => '30%']" :value="(string) ($p?->share_bp ?? 5000)" />
                @endfor
            </div>
            <p class="field__hint mt-3">مجموع النسبتين لازم يساوي 100%.</p>
        </x-ui.modal>
    @endcan
@endpush
