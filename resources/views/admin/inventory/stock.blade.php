@extends('layouts.admin')
@section('title', 'حركة المخزون')
@section('content')
    <x-ui.page-header title="حركة المخزون" description="كل دخول وخروج للأصناف: شراء، صرف لطلبات، تحويل بين المخازن وجرد.">
        @can('inventory.adjust')<a class="btn btn-outline" href="{{ route('admin.stock.count') }}"><i data-lucide="clipboard-check"></i>جرد</a>@endcan
        @can('inventory.transfer')<a class="btn btn-primary" href="{{ route('admin.stock.transfer.create') }}"><i data-lucide="arrow-left-right"></i>تحويل مخزون</a>@endcan
    </x-ui.page-header>

    <x-ui.filters>
        <x-ui.date-range :from="request('from', '')" :to="request('to', '')" />
        <x-ui.select name="product_id" label="الصنف" :options="$products" :value="request('product_id')" placeholder="الكل" />
        <x-ui.select name="stock_location_id" label="المخزن" :options="$locations" :value="request('stock_location_id')" placeholder="الكل" />
        <x-ui.select name="type" label="نوع الحركة" :options="trans('inventory.types')" :value="request('type')" placeholder="الكل" />
    </x-ui.filters>

    <x-ui.panel title="الحركات" flush>
        @include('admin.inventory.movements')
    </x-ui.panel>
@endsection
