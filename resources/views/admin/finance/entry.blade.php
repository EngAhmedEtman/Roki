@extends('layouts.admin')
@php
    $page = [
        'expense' => ['المصروفات', 'إعلانات ومصروفات تشغيل — من حساب الشركة أو من جيب شريك.', 'مصروف جديد', 'tx-expense', 'receipt'],
        'other_income' => ['الإيرادات الأخرى', 'أي دخل غير الطلبات: بيع بصمة، بيع تصميم…', 'إيراد جديد', 'tx-other-income', 'badge-dollar-sign'],
        'transfer' => ['التحويلات بين الحسابات', 'نقل فلوس من حساب لحساب مع رسوم التحويل إن وجدت.', 'تحويل جديد', 'tx-transfer', 'arrow-left-right'],
    ][$mode];
    $categoryNames = $categories;
@endphp
@section('title', $page[0])
@section('content')
    <x-ui.page-header :title="$page[0]" :description="$page[1]">
        @if($mode === 'expense')
            @can('partners.manage')<button type="button" class="btn btn-outline" data-modal-open="tx-partner-paid-expense"><i data-lucide="hand-coins"></i>دفعه شريك من جيبه</button>@endcan
        @endif
        @if($mode !== 'transfer')
            @can('settings.manage')<button type="button" class="btn btn-ghost" data-modal-open="category-form"><i data-lucide="tags"></i>بند جديد</button>@endcan
        @endif
        <button type="button" class="btn btn-primary" data-modal-open="{{ $page[3] }}"><i data-lucide="plus"></i>{{ $page[2] }}</button>
    </x-ui.page-header>

    <x-ui.filters>
        <x-ui.date-range :from="$filters['from']" :to="$filters['to']" />
        @if($mode !== 'transfer')
            <x-ui.select name="ledger_category_id" label="البند" :options="$categories" :value="request('ledger_category_id')" placeholder="الكل" />
        @endif
        <x-ui.select name="account_id" label="الحساب" :options="$accounts" :value="request('account_id')" placeholder="الكل" />
        @if($mode === 'expense')
            <x-ui.select name="platform" label="المنصة" :options="['facebook' => 'فيسبوك', 'instagram' => 'إنستجرام', 'tiktok' => 'تيك توك', 'google' => 'جوجل', 'other' => 'أخرى']" :value="request('platform')" placeholder="الكل" />
        @endif
        <x-ui.input name="q" label="بحث في الملاحظات" :value="request('q')" />
    </x-ui.filters>

    <div class="metrics">
        <x-ui.metric :label="'إجمالي '.($mode === 'expense' ? 'المصروفات' : ($mode === 'transfer' ? 'المحوَّل' : 'الإيرادات')).' في الفترة'" :cents="$summary['total']" :icon="$page[4]" :tone="$mode === 'expense' ? 'danger' : ($mode === 'transfer' ? 'info' : 'success')" />
        <x-ui.metric label="عدد العمليات" :value="number_format($summary['count'])" icon="hash" tone="neutral" />
        @if($mode === 'expense')
            <x-ui.metric label="منها من جيب الشركاء" :cents="$summary['partner']" icon="hand-coins" tone="warning" hint="بتتسوّى بين الشريكين" />
        @endif
        @if($mode === 'transfer')
            <x-ui.metric label="رسوم التحويلات" :cents="$summary['fees']" icon="percent" tone="warning" />
        @endif
        @foreach($summary['byCategory']->take($mode === 'expense' ? 1 : 2) as $categoryId => $total)
            <x-ui.metric :label="'أكبر بند: '.($categoryNames[$categoryId] ?? '—')" :cents="(int) $total" icon="chart-pie" tone="violet" />
        @endforeach
    </div>

    @if($summary['byCategory']->count() > 1)
        <x-ui.panel title="التوزيع حسب البند" icon="chart-pie" tone="violet">
            @php $max = max(1, (int) $summary['byCategory']->max()); @endphp
            <div class="stack" style="gap:10px">
                @foreach($summary['byCategory'] as $categoryId => $total)
                    <div>
                        <div class="row-between text-xs mb-1"><span class="font-semibold">{{ $categoryNames[$categoryId] ?? '—' }}</span><x-ui.money :cents="(int) $total" /></div>
                        <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full" style="width: {{ round($total / $max * 100) }}%; background: var(--primary)"></div></div>
                    </div>
                @endforeach
            </div>
        </x-ui.panel>
    @endif

    <x-ui.panel :title="'سجل '.$page[0]" flush>
        @include('admin.finance.ledger-table')
    </x-ui.panel>
@endsection
@push('modals')
    @if($mode === 'expense')
        <x-ui.transaction-form type="expense" open-on="new" />
        @can('partners.manage')<x-ui.transaction-form type="partner_paid_expense" description="المبلغ بيتحسب للشريك في التسوية، ومش بيخرج من أي حساب للشركة." />@endcan
    @elseif($mode === 'other_income')
        <x-ui.transaction-form type="other_income" open-on="new" />
    @else
        <x-ui.transaction-form type="transfer" open-on="new" />
    @endif
    @can('settings.manage')
        <x-ui.modal id="category-form" title="بند جديد" icon="tags" size="sm" :action="route('admin.categories.store')" submit="إضافة">
            <div class="form-grid form-grid--1">
                <x-ui.input name="name" label="اسم البند" required maxlength="200" />
                <x-ui.select name="kind" label="النوع" :options="['expense' => 'مصروف', 'income' => 'إيراد']" :value="$mode === 'other_income' ? 'income' : 'expense'" />
            </div>
        </x-ui.modal>
    @endcan
@endpush
