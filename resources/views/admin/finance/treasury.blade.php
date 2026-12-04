@extends('layouts.admin')
@section('content')<x-ui.page-header title="الخزنة والحسابات" description="الأرصدة محسوبة من سجل الحركات." />
<div class="ui-grid">@foreach($accounts as $account)<x-ui.card><h2 class="font-bold">{{ $account->name }} @if(!$account->is_active)<x-ui.badge tone="danger">موقوف</x-ui.badge>@endif</h2><p>{{ \App\Models\Account::TYPES[$account->type] }} · {{ $account->employee?->name ?? $account->partner?->name }}</p><p class="text-2xl my-4"><x-ui.money :cents="$balances[$account->id]" /></p><a class="ui-button" href="{{ route('admin.accounts.show',$account) }}">كشف الحساب</a>@can('accounts.manage')<details class="mt-4"><summary>تعديل الحساب</summary>@include('admin.finance.account-form')</details>@endcan</x-ui.card>@endforeach</div>
<x-ui.card><h2 class="font-bold">الإجمالي حسب نوع الحساب</h2>@foreach($accounts->groupBy('type') as $type=>$group)<p>{{ \App\Models\Account::TYPES[$type] }}: <x-ui.money :cents="$group->sum(fn($a)=>$balances[$a->id])" /></p>@endforeach</x-ui.card>
@can('transfers.create')<x-ui.modal title="تحويل بين الحسابات"><x-ui.transaction-form type="transfer" /></x-ui.modal>@endcan
@can('accounts.manage')<x-ui.modal title="إضافة حساب">@include('admin.finance.account-form',['account'=>new \App\Models\Account(['is_active'=>true])])</x-ui.modal>@endcan
@endsection
