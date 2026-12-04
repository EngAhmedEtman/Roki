@extends('layouts.admin')
@section('title', 'كشف حساب '.$account->name)
@php
    $in = $rows->whereNull('reversed_at')->whereNull('reversal_of_id')->where('to_account_id', $account->id)->sum('amount_cents');
    $out = $rows->whereNull('reversed_at')->whereNull('reversal_of_id')->where('from_account_id', $account->id)->sum('amount_cents');
@endphp
@section('content')
    <x-ui.page-header :title="'كشف حساب '.$account->name" :description="(\App\Models\Account::TYPES[$account->type] ?? '').($account->identifier ? ' · '.$account->identifier : '')" :back="route('admin.treasury')" :crumbs="['الخزنة' => route('admin.treasury'), $account->name => null]">
        @can('reports.export')<a class="btn btn-outline" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><i data-lucide="file-spreadsheet"></i>تصدير Excel</a>@endcan
        <button type="button" class="btn btn-outline" onclick="print()"><i data-lucide="printer"></i>طباعة</button>
        @can('accounts.manage')<button type="button" class="btn btn-primary" data-modal-open="tx-opening-balance"><i data-lucide="flag"></i>رصيد افتتاحي</button>@endcan
    </x-ui.page-header>

    <x-ui.filters><x-ui.date-range :from="$from" :to="$to" /></x-ui.filters>

    <div class="metrics">
        <x-ui.metric label="رصيد أول المدة" :cents="$opening" icon="flag" tone="neutral" />
        <x-ui.metric label="داخل" :cents="$in" icon="arrow-down-left" tone="success" />
        <x-ui.metric label="خارج" :cents="$out" icon="arrow-up-right" tone="danger" />
        <x-ui.metric label="رصيد آخر المدة" :cents="$running" icon="wallet" tone="primary" />
    </div>

    <x-ui.panel title="الحركات" :description="'من '.\Carbon\Carbon::parse($from)->format('d/m/Y').' إلى '.\Carbon\Carbon::parse($to)->format('d/m/Y')" flush>
        @include('admin.finance.ledger-table', ['account' => $account])
    </x-ui.panel>
@endsection
@push('modals')
    @can('accounts.manage')<x-ui.transaction-form type="opening_balance" :account="$account->id" :description="'إضافة رصيد افتتاحي لحساب '.$account->name" />@endcan
@endpush
