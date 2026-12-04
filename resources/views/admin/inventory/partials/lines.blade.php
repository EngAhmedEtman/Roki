{{--
    Line items editor: items[i][product_id], items[i][quantity] and optionally items[i][unit_cost], items[i][stock_location_id].
    Vars: $lineProducts, $withCost (bool), $locations (id => name, optional), $stock (product_id => qty, optional), $defaultLocation.
--}}
@php
    $withCost = $withCost ?? false;
    $locations = $locations ?? null;
    $stock = $stock ?? null;
    $defaultLocation = $defaultLocation ?? null;
    $oldRows = array_values(old('items', [])) ?: array_values($rows ?? []) ?: [['product_id' => request('product'), 'quantity' => '', 'unit_cost' => '', 'stock_location_id' => $defaultLocation]];
    $line = function ($index, $row) use ($lineProducts, $withCost, $locations, $stock, $defaultLocation) {
        return view('admin.inventory.partials.line', compact('index', 'row', 'lineProducts', 'withCost', 'locations', 'stock', 'defaultLocation'))->render();
    };
@endphp
<div data-lines>
    <div class="table-wrap">
        <table class="data-table lines-table">
            <thead>
                <tr>
                    <th style="min-width:200px">الصنف</th>
                    <th style="width:110px">الكمية</th>
                    @if($withCost)<th style="width:150px">سعر الوحدة</th>@endif
                    @if($locations)<th style="width:170px">المخزن</th>@endif
                    @if($withCost)<th class="num" style="width:120px">الإجمالي</th>@endif
                    <th style="width:44px"></th>
                </tr>
            </thead>
            <tbody data-lines-body>
                @foreach($oldRows as $i => $row){!! $line($i, $row) !!}@endforeach
            </tbody>
        </table>
    </div>
    <template data-line-template>{!! $line('__i__', []) !!}</template>
    <div class="row-between mt-3 flex-wrap">
        <button type="button" class="btn btn-soft btn-sm" data-line-add><i data-lucide="plus"></i>إضافة صنف</button>
        @if($withCost)<div class="text-sm">الإجمالي: <strong data-lines-total>0 ج.م</strong></div>@endif
    </div>
    @error('items')<p class="field__error mt-2">{{ $message }}</p>@enderror
</div>
