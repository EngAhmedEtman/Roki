@extends('layouts.admin')
@section('title', 'فاتورة شراء #'.$purchase->id)
@section('content')
    <x-ui.page-header :title="'فاتورة شراء #'.$purchase->id" :description="$purchase->supplier?->name.' · '.$purchase->occurred_on->format('d/m/Y')" :back="route('admin.purchases')" :crumbs="['المشتريات' => route('admin.purchases'), '#'.$purchase->id => null]">
        <button type="button" class="btn btn-outline" onclick="print()"><i data-lucide="printer"></i>طباعة</button>
        @if($purchase->supplier)<a class="btn btn-outline" href="{{ route('admin.suppliers.show', $purchase->supplier) }}"><i data-lucide="file-text"></i>كشف المورد</a>@endif
    </x-ui.page-header>

    <div class="grid grid-sidebar">
        <x-ui.panel title="الأصناف" flush>
            <x-ui.table>
                <thead><tr><th>الصنف</th><th>المخزن</th><th class="num">الكمية</th><th class="num">سعر الوحدة</th><th class="num">الإجمالي</th></tr></thead>
                <tbody>
                    @foreach($purchase->items as $item)
                        <tr>
                            <td class="cell-main">@if($item->product)<a class="cell-title" href="{{ route('admin.products.show', $item->product) }}">{{ $item->product->name }}</a>@else — @endif</td>
                            <td data-label="المخزن">{{ $locations[$item->stock_location_id] ?? '—' }}</td>
                            <td data-label="الكمية" class="num">{{ number_format($item->quantity) }} {{ $item->product?->unit }}</td>
                            <td data-label="سعر الوحدة" class="num"><x-ui.money :cents="$item->unit_cost_cents" /></td>
                            <td data-label="الإجمالي" class="num"><x-ui.money :cents="$item->total_cents" /></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td colspan="4">الإجمالي</td><td class="num"><x-ui.money :cents="$purchase->total_cents" /></td></tr></tfoot>
            </x-ui.table>
        </x-ui.panel>
        <x-ui.panel title="الملخص" icon="receipt">
            <dl class="summary-list">
                <div><dt>المورد</dt><dd>{{ $purchase->supplier?->name }}</dd></div>
                <div><dt>التاريخ</dt><dd>{{ $purchase->occurred_on->format('d/m/Y') }}</dd></div>
                @if($purchase->reference)<div><dt>رقم فاتورة المورد</dt><dd>{{ $purchase->reference }}</dd></div>@endif
                <div><dt>المدفوع وقت الشراء</dt><dd><x-ui.money :cents="$payments->whereNull('reversed_at')->sum('amount_cents')" /></dd></div>
                @foreach($payments as $payment)<div><dt class="text-xs">من {{ $payment->fromAccount?->name }}</dt><dd class="text-xs">{{ $payment->reversed_at ? 'معكوسة' : '' }}</dd></div>@endforeach
                <div class="is-total"><dt>إجمالي الفاتورة</dt><dd><x-ui.money :cents="$purchase->total_cents" /></dd></div>
            </dl>
        </x-ui.panel>
    </div>
@endsection
