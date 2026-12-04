@extends('layouts.admin')
@section('title', $product->name)
@php
    $costs = auth()->user()->can('inventory.view_costs');
    $total = (int) $byLocation->sum();
    $buy = \App\Services\Inventory\InventoryService::toBuy($total, $reserved);
@endphp
@section('content')
    <x-ui.page-header :title="$product->name" :description="$product->stock_label.' · '.($product->category?->name ?? 'بدون تصنيف')" :back="route('admin.products')" :crumbs="['الأصناف' => route('admin.products'), $product->name => null]">
        @can('inventory.purchase')<a class="btn btn-outline" href="{{ route('admin.purchases.create', ['product' => $product->id]) }}"><i data-lucide="shopping-cart"></i>شراء</a>@endcan
        @can('inventory.manage')
            <button type="button" class="btn btn-primary" data-modal-open="product-form" data-title="تعديل {{ $product->name }}" data-action="{{ route('admin.products.update', $product) }}" data-fill="{{ json_encode(['name' => $product->name, 'track_stock' => $product->track_stock ? '1' : '0', 'cost' => \App\Support\Money::number((int) $product->cost_cents), 'sale_price' => \App\Support\Money::number((int) $product->sale_price_cents), 'unit' => $product->unit, 'product_category_id' => $product->product_category_id, 'sku' => $product->sku, 'min_qty' => $product->min_qty, 'is_active' => $product->is_active ? '1' : '0', 'notes' => $product->notes]) }}"><i data-lucide="pencil"></i>تعديل</button>
        @endcan
    </x-ui.page-header>

    @if(! $product->is_active)<div class="callout tone-warning mb-4">الصنف موقوف — مش هيظهر في الطلبات والمشتريات الجديدة.</div>@endif

    <div class="metrics">
        <x-ui.metric label="الرصيد الكلي (المخزن + العهد)" :value="number_format($total).' '.$product->unit" icon="package" :tone="$total < 0 ? 'danger' : 'primary'" :hint="$total < 0 ? 'اتخصم في طلبات قبل ما يتشرى' : null" />
        @if($location === null)
            <x-ui.metric label="محجوز لطلبات تحت التجهيز" :value="number_format($reserved).' '.$product->unit" icon="clipboard-list" tone="warning" />
            <x-ui.metric label="مطلوب شراؤه" :value="number_format($buy).' '.$product->unit" icon="shopping-basket" :tone="$buy ? 'danger' : 'neutral'" :href="$buy ? route('admin.purchases.create', ['fill' => 1]) : null" />
        @endif
        @if($costs)
            <x-ui.metric label="سعر التكلفة الحالي" :cents="$product->cost_cents" icon="tag" tone="neutral" hint="آخر سعر شراء أو السعر المحدد" />
            <x-ui.metric label="قيمة المخزون" :cents="max(0, $total) * $product->cost_cents" icon="coins" tone="success" />
        @endif
        <x-ui.metric label="سعر البيع الافتراضي" :cents="$product->sale_price_cents" icon="badge-dollar-sign" tone="violet" />
    </div>

    <div class="grid grid-sidebar">
        <x-ui.panel title="كارت الصنف (الحركات)" flush>
            @include('admin.inventory.movements', ['showProduct' => false])
        </x-ui.panel>
        <div class="stack">
            @if($openOrders->isNotEmpty())
                <x-ui.panel title="طلبات حاجزة الصنف" description="لسه ماتخصمتش — بتتخصم لما الطلب يبقى «جاهز»." icon="clipboard-list" tone="warning" flush>
                    <div class="list-rows">
                        @foreach($openOrders as $o)
                            <a class="list-row" href="{{ route('admin.orders.show', $o) }}"><span>{{ $o->code }} · {{ $o->customer_name }}<span class="cell-sub">{{ \App\Models\CustomerOrder::STATUSES[$o->status] ?? $o->status }}</span></span><span class="text-muted">›</span></a>
                        @endforeach
                    </div>
                </x-ui.panel>
            @endif
            <x-ui.panel title="الرصيد حسب المخزن" icon="warehouse" flush>
                <div class="list-rows">
                    @foreach($locations as $loc)
                        @php $qty = (int) ($byLocation[$loc->id] ?? 0); @endphp
                        @continue($qty === 0 && ! $loc->is_default)
                        <div><span>{{ $loc->name }}</span><strong @class(['text-danger' => $qty < 0])>{{ number_format($qty) }} {{ $product->unit }}</strong></div>
                    @endforeach
                </div>
            </x-ui.panel>
            @if($costs && $purchases->isNotEmpty())
                <x-ui.panel title="آخر أسعار الشراء" icon="history" flush>
                    <div class="list-rows">
                        @foreach($purchases as $row)
                            <a class="list-row" href="{{ route('admin.purchases.show', $row->purchase_id) }}"><span>{{ \Carbon\Carbon::parse($row->occurred_on)->format('d/m/Y') }}<span class="cell-sub">{{ $row->supplier_name }} · {{ number_format($row->quantity) }}</span></span><x-ui.money :cents="$row->unit_cost_cents" /></a>
                        @endforeach
                    </div>
                </x-ui.panel>
            @endif
            @if($product->notes)<x-ui.panel title="ملاحظات"><p class="text-sm whitespace-pre-line">{{ $product->notes }}</p></x-ui.panel>@endif
        </div>
    </div>
@endsection
@push('modals')
    @can('inventory.manage')@include('admin.inventory.product-form')@endcan
@endpush
