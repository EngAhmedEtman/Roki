@extends('layouts.admin')
@section('title', 'سجل الحركات')
@php
    $types = collect(\App\Services\Finance\LedgerService::SHAPES)->keys()->push('reversal')->mapWithKeys(fn ($t) => [$t => __('finance.types.'.$t)]);
@endphp
@section('content')
    <x-ui.page-header title="سجل الحركات" description="كل حركة مالية في النظام. التصحيح بيتم بقيد عكسي، ومفيش حذف." />

    <x-ui.filters>
        <x-ui.date-range from="" to="" />
        <x-ui.select name="type" label="النوع" :options="$types" :value="request('type')" placeholder="الكل" />
        <x-ui.select name="account_id" label="الحساب" :options="$accounts" :value="request('account_id')" placeholder="الكل" />
        <x-ui.select name="ledger_category_id" label="البند" :options="$categories" :value="request('ledger_category_id')" placeholder="الكل" />
        <x-ui.select name="partner_id" label="الشريك" :options="$partners" :value="request('partner_id')" placeholder="الكل" />
        <x-ui.select name="employee_id" label="الموظف" :options="$employees" :value="request('employee_id')" placeholder="الكل" />
        <x-ui.select name="created_by" label="سجّلها" :options="$users" :value="request('created_by')" placeholder="الكل" />
        <x-ui.input name="customer_order_id" label="رقم الطلب" :value="request('customer_order_id')" inputmode="numeric" dir="ltr" />
    </x-ui.filters>

    <x-ui.panel title="الحركات" :description="'عدد النتائج: '.number_format($rows->total())" flush>
        @include('admin.finance.ledger-table')
    </x-ui.panel>
@endsection
