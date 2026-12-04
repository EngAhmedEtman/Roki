@php $costs = auth()->user()->can('inventory.view_costs'); @endphp
@php $showProduct = $showProduct ?? true; @endphp
@if($movements->isEmpty())
    <x-ui.empty title="لا توجد حركات" icon="arrow-left-right" />
@else
    <x-ui.table>
        <thead>
            <tr>
                <th>التاريخ</th>
                @if($showProduct)<th>الصنف</th>@endif
                <th>الحركة</th><th>المخزن</th><th class="num">الكمية</th>
                @if($costs)<th class="num">سعر الوحدة</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach($movements as $m)
                <tr>
                    <td data-label="التاريخ" class="whitespace-nowrap">{{ $m->occurred_on->format('d/m/Y') }}</td>
                    @if($showProduct)<td class="cell-main">@if($m->product)<a class="cell-title" href="{{ route('admin.products.show', $m->product) }}">{{ $m->product->name }}</a>@endif</td>@endif
                    <td data-label="الحركة">
                        <x-ui.badge :tone="$m->quantity > 0 ? 'success' : 'danger'" plain>{{ __('inventory.types.'.$m->type) }}</x-ui.badge>
                        <span class="cell-sub">
                            @if($m->customer_order_id)<a class="link" href="{{ route('admin.orders.show', $m->customer_order_id) }}">طلب #{{ $m->customer_order_id }}</a>@endif
                            @if($m->purchase_id ?? null)<a class="link" href="{{ route('admin.purchases.show', $m->purchase_id) }}">فاتورة #{{ $m->purchase_id }}</a>@endif
                            {{ \Illuminate\Support\Str::limit($m->reason, 60) }}
                        </span>
                    </td>
                    <td data-label="المخزن">{{ $m->location?->name }}</td>
                    <td data-label="الكمية" class="num"><span @class(['font-bold', 'amount-in' => $m->quantity > 0, 'amount-out' => $m->quantity < 0])>{{ $m->quantity > 0 ? '+' : '' }}{{ number_format($m->quantity) }}</span></td>
                    @if($costs)<td data-label="سعر الوحدة" class="num"><x-ui.money :cents="$m->unit_cost_cents" /></td>@endif
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>
    @if($movements->hasPages())<div class="pagination-wrap">{{ $movements->links() }}</div>@endif
@endif
