@extends('layouts.admin')
@section('title', 'المشتريات')
@section('content')
    <x-ui.page-header title="المشتريات" description="فواتير شراء الأصناف من الموردين. آخر سعر شراء بيبقى سعر التكلفة الحالي.">
        <a class="btn btn-outline" href="{{ route('admin.suppliers') }}"><i data-lucide="truck"></i>الموردون</a>
        <a class="btn btn-primary" href="{{ route('admin.purchases.create') }}"><i data-lucide="plus"></i>فاتورة شراء</a>
    </x-ui.page-header>

    <x-ui.filters>
        <x-ui.date-range :from="request('from', '')" :to="request('to', '')" />
        <x-ui.select name="supplier_id" label="المورد" :options="$suppliers" :value="request('supplier_id')" placeholder="الكل" />
    </x-ui.filters>

    <div class="metrics">
        <x-ui.metric label="إجمالي المشتريات" :cents="$total" icon="shopping-cart" tone="violet" />
        <x-ui.metric label="عدد الفواتير" :value="number_format($purchases->total())" icon="file-text" tone="neutral" />
    </div>

    <x-ui.panel title="الفواتير" flush>
        @if($purchases->isEmpty())
            <x-ui.empty title="لا توجد فواتير شراء" text="سجّل أول فاتورة علشان يدخل المخزون ويتحدد سعر التكلفة." icon="shopping-cart">
                <a class="btn btn-primary" href="{{ route('admin.purchases.create') }}"><i data-lucide="plus"></i>فاتورة شراء</a>
            </x-ui.empty>
        @else
            <x-ui.table>
                <thead><tr><th>الفاتورة</th><th>المورد</th><th>الأصناف</th><th class="num">الإجمالي</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($purchases as $purchase)
                        <tr>
                            <td class="cell-main"><a class="cell-title" href="{{ route('admin.purchases.show', $purchase) }}">#{{ $purchase->id }}</a><span class="cell-sub">{{ $purchase->occurred_on->format('d/m/Y') }}@if($purchase->reference) · {{ $purchase->reference }}@endif</span></td>
                            <td data-label="المورد">{{ $purchase->supplier?->name }}</td>
                            <td data-label="الأصناف"><span class="text-muted">{{ $purchase->items->map(fn ($i) => ($i->product?->name ?? '—').' × '.$i->quantity)->take(3)->join('، ') }}@if($purchase->items->count() > 3) +{{ $purchase->items->count() - 3 }}@endif</span></td>
                            <td data-label="الإجمالي" class="num"><x-ui.money :cents="$purchase->total_cents" /></td>
                            <td class="actions"><a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.purchases.show', $purchase) }}" aria-label="عرض"><i data-lucide="chevron-left"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            @if($purchases->hasPages())<div class="pagination-wrap">{{ $purchases->links() }}</div>@endif
        @endif
    </x-ui.panel>
@endsection
