@extends('layouts.admin')
@section('title', 'الأصناف والمخزون')
@php $costs = auth()->user()->can('inventory.view_costs'); @endphp
@section('content')
    <x-ui.page-header title="الأصناف والمخزون" :description="auth()->user()->can('inventory.view_costs') ? 'سعر التكلفة = آخر سعر شراء (أو السعر اللي تحدده). قيمة المخزون = الكمية × سعر التكلفة الحالي.' : 'الأصناف المتاحة وكمياتها.'">
        @can('inventory.manage')
            <button type="button" class="btn btn-ghost" data-modal-open="category-form"><i data-lucide="tags"></i>تصنيف</button>
            <button type="button" class="btn btn-outline" data-modal-open="template-form"><i data-lucide="package-open"></i>قالب تغليف</button>
        @endcan
        @can('inventory.purchase')<a class="btn btn-outline" href="{{ route('admin.purchases.create', $summary['to_buy'] ? ['fill' => 1] : []) }}"><i data-lucide="shopping-cart"></i>{{ $summary['to_buy'] ? 'اشتري المطلوب' : 'فاتورة شراء' }}</a>@endcan
        @can('inventory.manage')<button type="button" class="btn btn-primary" data-modal-open="product-form"><i data-lucide="plus"></i>صنف جديد</button>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="أصناف نشطة" :value="$summary['count']" icon="package" tone="primary" />
        @if($costs)<x-ui.metric label="قيمة المخزون الحالية" :cents="$summary['value']" icon="coins" tone="success" />@endif
        <x-ui.metric label="قربت تخلص" :value="$summary['low']" icon="triangle-alert" tone="warning" :href="route('admin.products', ['state' => 'low'])" />
        <x-ui.metric label="مطلوب شراؤها" :value="$summary['to_buy']" icon="shopping-basket" tone="danger" :href="route('admin.products', ['state' => 'to_buy'])" hint="الطلبات المفتوحة محتاجة أكتر من الموجود" />
    </div>

    <x-ui.filters>
        <x-ui.input name="q" label="بحث" :value="request('q')" placeholder="اسم الصنف أو الكود" />
        <x-ui.select name="category" label="التصنيف" :options="$categories" :value="request('category')" placeholder="الكل" />
        <x-ui.select name="kind" label="النوع" :options="['stock' => 'مخزني', 'on_demand' => 'يُشترى عند الطلب']" :value="request('kind')" placeholder="الكل" />
        <x-ui.select name="state" label="الحالة" :options="['low' => 'قربت تخلص', 'to_buy' => 'مطلوب شراؤها', 'inactive' => 'موقوفة']" :value="request('state')" placeholder="الكل" />
    </x-ui.filters>

    <x-ui.panel :title="'الأصناف ('.$products->count().')'" flush>
        @if($products->isEmpty())
            <x-ui.empty title="لا توجد أصناف" text="ضيف الشوكولاتة والعلب والأكياس والشرائط وأي منتج بتستخدمه في الطلبات." icon="package">
                @can('inventory.manage')<button type="button" class="btn btn-primary" data-modal-open="product-form"><i data-lucide="plus"></i>صنف جديد</button>@endcan
            </x-ui.empty>
        @else
            <x-ui.table>
                <thead>
                    <tr>
                        <th>الصنف</th><th>النوع</th><th class="num">الرصيد</th><th class="num">محجوز لطلبات</th><th class="num">مطلوب شراؤه</th>
                        @if($costs)<th class="num">سعر التكلفة</th>@endif
                        <th class="num">سعر البيع</th>
                        @if($costs)<th class="num">قيمة المخزون</th>@endif
                        <th class="actions"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($products as $product)
                        @php $qty = $quantities[$product->id] ?? 0; $held = $reserved[$product->id] ?? 0; $buy = $need[$product->id] ?? 0; @endphp
                        <tr @class(['is-muted' => ! $product->is_active])>
                            <td class="cell-main">
                                <a class="cell-title" href="{{ route('admin.products.show', $product) }}">{{ $product->name }}</a>
                                <span class="cell-sub">{{ $product->category?->name ?? 'بدون تصنيف' }}@if($product->sku) · <bdi>{{ $product->sku }}</bdi>@endif</span>
                            </td>
                            <td data-label="النوع"><x-ui.badge :tone="$product->track_stock ? 'info' : 'violet'" plain>{{ $product->stock_label }}</x-ui.badge></td>
                            <td data-label="الرصيد" class="num">
                                <span @class(['font-bold', 'text-danger' => $qty < 0, 'text-warning' => $qty >= 0 && $product->track_stock && $qty <= $product->min_qty])>{{ number_format($qty) }}</span> <span class="text-muted text-xs">{{ $product->unit }}</span>
                                @if($qty < 0)<span class="cell-sub text-danger">اتخصم قبل ما يتشرى</span>
                                @elseif($product->track_stock && $product->is_active && $qty <= $product->min_qty)<span class="cell-sub text-warning">قرب يخلص</span>@endif
                            </td>
                            <td data-label="محجوز لطلبات" class="num">@if($held){{ number_format($held) }}@else<span class="text-muted">—</span>@endif</td>
                            <td data-label="مطلوب شراؤه" class="num">@if($buy)<span class="font-bold text-danger">{{ number_format($buy) }}</span>@else<span class="text-muted">—</span>@endif</td>
                            @if($costs)<td data-label="سعر التكلفة" class="num"><x-ui.money :cents="$product->cost_cents" /></td>@endif
                            <td data-label="سعر البيع" class="num">@if($product->sale_price_cents)<x-ui.money :cents="$product->sale_price_cents" />@else<span class="text-muted">—</span>@endif</td>
                            @if($costs)<td data-label="قيمة المخزون" class="num"><x-ui.money :cents="max(0, $qty) * $product->cost_cents" /></td>@endif
                            <td class="actions">
                                @can('inventory.manage')
                                    <button type="button" class="btn btn-ghost btn-icon btn-sm" title="تعديل" aria-label="تعديل {{ $product->name }}" data-modal-open="product-form" data-title="تعديل {{ $product->name }}" data-action="{{ route('admin.products.update', $product) }}" data-fill="{{ json_encode(['name' => $product->name, 'track_stock' => $product->track_stock ? '1' : '0', 'cost' => \App\Support\Money::number((int) $product->cost_cents), 'sale_price' => \App\Support\Money::number((int) $product->sale_price_cents), 'unit' => $product->unit, 'product_category_id' => $product->product_category_id, 'sku' => $product->sku, 'min_qty' => $product->min_qty, 'is_active' => $product->is_active ? '1' : '0', 'notes' => $product->notes]) }}"><i data-lucide="pencil"></i></button>
                                @endcan
                                <a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.products.show', $product) }}" title="كارت الصنف" aria-label="كارت الصنف"><i data-lucide="chevron-left"></i></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>

    @if($templates->isNotEmpty())
        <x-ui.panel title="قوالب التغليف" description="مجموعة مستلزمات جاهزة تطبّقها على الطلب مرة واحدة (علبة + كيس + شريطة…)." icon="package-open" tone="violet" flush>
            <div class="list-rows">
                @foreach($templates as $template)
                    <div>
                        <strong>{{ $template->name }}</strong>
                        <span class="text-muted text-xs text-end">@foreach($template->items as $item){{ $productNames[$item->product_id] ?? '—' }} × {{ $item->quantity }}@unless($loop->last)، @endunless @endforeach</span>
                    </div>
                @endforeach
            </div>
        </x-ui.panel>
    @endif
@endsection
@push('modals')
    @can('inventory.manage')
        @include('admin.inventory.product-form')
        <x-ui.modal id="category-form" title="تصنيف جديد" icon="tags" size="sm" :action="route('admin.products.categories')" submit="إضافة">
            <div class="form-grid form-grid--1"><x-ui.input name="name" label="اسم التصنيف" required maxlength="100" placeholder="مثال: شوكولاتة" /></div>
        </x-ui.modal>
        <x-ui.modal id="template-form" title="قالب تغليف جديد" icon="package-open" tone="violet" size="lg" :action="route('admin.packaging.store')" submit="حفظ القالب">
            <div class="form-grid form-grid--1 mb-4"><x-ui.input name="name" label="اسم القالب" required maxlength="200" placeholder="مثال: علبة صغيرة كاملة" /></div>
            @include('admin.inventory.partials.lines', ['lineProducts' => \App\Models\Product::where('is_active', true)->orderBy('name')->get(), 'withCost' => false])
        </x-ui.modal>
    @endcan
@endpush
