@extends('layouts.admin')
@section('title', 'كشف حساب '.$supplier->name)
@section('content')
    <x-ui.page-header :title="'كشف حساب '.$supplier->name" :description="$supplier->phone" :back="route('admin.suppliers')" :crumbs="['الموردون' => route('admin.suppliers'), $supplier->name => null]">
        <button type="button" class="btn btn-outline" onclick="print()"><i data-lucide="printer"></i>طباعة</button>
        @can('suppliers.pay')<button type="button" class="btn btn-primary" data-modal-open="tx-supplier-payment" @if($balance > 0) data-fill="{{ json_encode(['amount' => \App\Support\Money::number($balance)]) }}" @endif><i data-lucide="hand-coins"></i>دفع للمورد</button>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="إجمالي الفواتير" :cents="$billed" icon="file-text" tone="neutral" />
        <x-ui.metric label="إجمالي المدفوع" :cents="$paid" icon="hand-coins" tone="success" />
        <x-ui.metric label="المستحق له" :cents="$balance" icon="scale" :tone="$balance > 0 ? 'warning' : 'primary'" />
    </div>

    <x-ui.panel title="الحركات" flush>
        @if($rows->isEmpty())
            <x-ui.empty title="لا توجد حركات" icon="file-text" />
        @else
            <x-ui.table>
                <thead><tr><th>التاريخ</th><th>البيان</th><th class="num">عليه (فواتير)</th><th class="num">له (مدفوعات)</th><th class="num">الرصيد</th></tr></thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td data-label="التاريخ">{{ $row->date->format('d/m/Y') }}</td>
                            <td class="cell-main">@if($row->url)<a class="cell-title" href="{{ $row->url }}">{{ $row->label }}</a>@else<span class="cell-title">{{ $row->label }}</span>@endif</td>
                            <td data-label="فواتير" class="num">@if($row->debit)<x-ui.money :cents="$row->debit" />@endif</td>
                            <td data-label="مدفوعات" class="num">@if($row->credit)<x-ui.money :cents="$row->credit" class="amount-in" />@endif</td>
                            <td data-label="الرصيد" class="num"><x-ui.money :cents="$row->balance" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>
@endsection
@push('modals')
    @can('suppliers.pay')<x-ui.transaction-form type="supplier_payment" :supplier="$supplier->id" :description="'دفعة لـ '.$supplier->name" />@endcan
@endpush
