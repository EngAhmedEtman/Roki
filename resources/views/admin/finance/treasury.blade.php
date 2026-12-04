@extends('layouts.admin')
@section('title', 'الخزنة والحسابات')
@php
    $icons = ['cash' => ['banknote', 'success'], 'vodafone_cash' => ['smartphone', 'danger'], 'instapay' => ['zap', 'violet'], 'bank' => ['landmark', 'info'], 'courier' => ['truck', 'warning'], 'custody' => ['briefcase', 'neutral']];
    $active = $accounts->where('is_active', true);
    $liquid = $active->whereNotIn('type', ['courier'])->sum(fn ($a) => $balances[$a->id] ?? 0);
    $courier = $active->where('type', 'courier')->sum(fn ($a) => $balances[$a->id] ?? 0);
    $custody = $active->where('type', 'custody')->sum(fn ($a) => $balances[$a->id] ?? 0);
@endphp
@section('content')
    <x-ui.page-header title="الخزنة والحسابات" description="كل الأرصدة محسوبة من سجل الحركات لحظياً.">
        @can('transfers.create')<button type="button" class="btn btn-outline" data-modal-open="tx-transfer"><i data-lucide="arrow-left-right"></i>تحويل بين الحسابات</button>@endcan
        @can('accounts.manage')<button type="button" class="btn btn-primary" data-modal-open="account-form"><i data-lucide="plus"></i>حساب جديد</button>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="إجمالي الفلوس المتاحة" :cents="$liquid" icon="wallet" tone="primary" hint="كل الحسابات ماعدا أراميكس" />
        <x-ui.metric label="منها عهد الموظفين" :cents="$custody" icon="briefcase" tone="neutral" />
        <x-ui.metric label="مستحق عند أراميكس" :cents="$courier" icon="truck" tone="warning" :href="auth()->user()->can('courier.view') ? route('admin.courier') : null" />
        <x-ui.metric label="عدد الحسابات النشطة" :value="$active->count()" icon="layers" tone="info" />
    </div>

    @foreach(['' => $accounts->where('is_active', true), 'حسابات موقوفة' => $accounts->where('is_active', false)] as $heading => $group)
        @continue($group->isEmpty())
        @if($heading)<h2 class="text-sm font-bold text-slate-500 mt-6 mb-3">{{ $heading }}</h2>@endif
        <div class="account-cards">
            @foreach($group as $account)
                @php [$icon, $tone] = $icons[$account->type] ?? ['wallet', 'primary']; @endphp
                <article @class(['account-card', 'is-inactive' => ! $account->is_active])>
                    <div class="account-card__head">
                        <span class="icon-tile tone-{{ $tone }}"><i data-lucide="{{ $icon }}"></i></span>
                        <div class="min-w-0">
                            <strong>{{ $account->name }}</strong>
                            <small>{{ \App\Models\Account::TYPES[$account->type] ?? $account->type }}@if($account->employee) · {{ $account->employee->name }}@elseif($account->partner) · مع {{ $account->partner->name }}@endif @if($account->identifier) · <bdi>{{ $account->identifier }}</bdi>@endif</small>
                        </div>
                    </div>
                    <div class="account-card__balance @if(($balances[$account->id] ?? 0) < 0) text-danger @endif"><x-ui.money :cents="$balances[$account->id] ?? 0" /></div>
                    <div class="account-card__actions">
                        <a class="btn btn-soft btn-sm" href="{{ route('admin.accounts.show', $account) }}"><i data-lucide="file-text"></i>كشف الحساب</a>
                        @can('accounts.manage')
                            <button type="button" class="btn btn-ghost btn-sm" data-modal-open="account-form" data-title="تعديل {{ $account->name }}" data-action="{{ route('admin.accounts.update', $account) }}" data-fill="{{ json_encode(['name' => $account->name, 'type' => $account->type, 'identifier' => $account->identifier, 'partner_id' => $account->partner_id, 'employee_id' => $account->employee_id, 'is_active' => $account->is_active ? '1' : '0', 'allow_negative' => $account->allow_negative]) }}"><i data-lucide="pencil"></i>تعديل</button>
                        @endcan
                    </div>
                </article>
            @endforeach
        </div>
    @endforeach

    @if($accounts->isEmpty())
        <x-ui.panel><x-ui.empty title="لا توجد حسابات" text="ابدأ بإضافة حساب الكاش وحسابات فودافون كاش وإنستاباي.">@can('accounts.manage')<button type="button" class="btn btn-primary" data-modal-open="account-form"><i data-lucide="plus"></i>حساب جديد</button>@endcan</x-ui.empty></x-ui.panel>
    @endif
@endsection
@push('modals')
    @can('transfers.create')<x-ui.transaction-form type="transfer" />@endcan
    @can('accounts.manage')@include('admin.finance.account-form')@endcan
@endpush
