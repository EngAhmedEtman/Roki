@php
    $user = auth()->user();
    $supplyProducts = $products ?? \App\Models\Product::where('is_active', true)->orderBy('name')->get();
    $supplyRows = old('supplies', $order->supplies->map(fn ($s) => ['product_id' => $s->product_id, 'quantity' => $s->quantity, 'unit_cost' => $s->unit_cost_cents !== null ? \App\Support\Money::number($s->unit_cost_cents) : ''])->all());
    $costOption = fn ($p) => $user->can('orders.view_costs') ? ' data-cost="'.e(\App\Support\Money::number((int) $p->cost_cents)).'"' : '';
@endphp
<section class="orders-panel">
    <h2>التوصيل والتحصيل</h2>
    <div class="orders-fields order-customer-fields">
        <label>مصدر الطلب<select name="source">@foreach(\App\Models\CustomerOrder::SOURCES as $key => $label)<option value="{{ $key }}" @selected(old('source', $order->source) === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>طريقة التسليم<select name="delivery_method">@foreach(['aramex' => 'أراميكس', 'employee' => 'موظف', 'pickup' => 'استلام من المكان'] as $key => $label)<option value="{{ $key }}" @selected(old('delivery_method', $order->delivery_method ?? 'aramex') === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>موظف التسليم<select name="delivery_employee_id"><option value="">—</option>@foreach(\App\Models\Employee::where('is_active', true)->get()->filter(fn ($e) => $user->can('accounts.view') || $e->user_id === $user->id) as $e)<option value="{{ $e->id }}" @selected(old('delivery_employee_id', $order->delivery_employee_id) == $e->id)>{{ $e->name }}</option>@endforeach</select></label>
        @unless($user->restrictToOwnCustody())<label>مخزن التنفيذ<select name="stock_location_id">@foreach(\App\Models\StockLocation::where('is_active', true)->orderByDesc('is_default')->get()->filter(fn ($l) => $user->can('accounts.view') || $l->employee_id === $user->employee?->id) as $l)<option value="{{ $l->id }}" @selected(old('stock_location_id', $order->stock_location_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></label>@endunless
        @can('employees.view')<label>الموظف صاحب الطلب (العمولة)<select name="sales_employee_id"><option value="">— بدون —</option>@foreach(\App\Models\Employee::where('is_active', true)->orWhere('id', $order->sales_employee_id)->orderBy('name')->get() as $e)<option value="{{ $e->id }}" data-commission-type="{{ $e->commission_type }}" data-commission-value="{{ (int) $e->commission_value }}" @selected((string) old('sales_employee_id', $order->exists ? $order->sales_employee_id : $user->employee?->id) === (string) $e->id)>{{ $e->name }}@if($e->commission_type !== 'none') · {{ $e->commissionLabel() }}@endif</option>@endforeach</select></label>@endcan
        <div class="span-2"><x-ui.account-select name="payment_account_id" receive :label="$order->exists ? 'حساب التحصيل عند التسليم' : 'العربون اتحوّل على'" :placeholder="$order->exists ? 'حسب طريقة التسليم' : 'اختر الحساب (لو في عربون)'" /></div>
    </div>

    <details class="order-item-options mt-3" @if($order->supplies->isNotEmpty() || old('supplies')) open @endif>
        <summary>مستلزمات التغليف ({{ count($supplyRows) }}) — مش بتتحسب على العميل</summary>
        <div class="orders-fields mt-2">
            <label>تطبيق قالب تغليف<select name="packaging_template_id"><option value="">بدون — هحدد المستلزمات يدوي</option>@foreach(\App\Models\PackagingTemplate::orderBy('name')->get() as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
        </div>
        <input type="hidden" name="supplies_present" value="1">
        <div id="order-supplies" class="order-supplies">
            @foreach($supplyRows as $i => $supply)
                <div class="order-supply-row" data-supply-row>
                    <label>الصنف<select data-supply-product name="supplies[{{ $i }}][product_id]">@foreach($supplyProducts as $p)<option value="{{ $p->id }}" {!! $costOption($p) !!} @selected(($supply['product_id'] ?? null) == $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                    <label>الكمية<input type="number" name="supplies[{{ $i }}][quantity]" value="{{ $supply['quantity'] ?? 1 }}" min="1" inputmode="numeric"></label>
                    @can('orders.view_costs')<label>تكلفة الواحدة<input type="text" data-money data-supply-cost name="supplies[{{ $i }}][unit_cost]" value="{{ $supply['unit_cost'] ?? '' }}" inputmode="decimal" dir="ltr" placeholder="تلقائي"></label>@endcan
                    <button type="button" class="order-remove-item" data-supply-remove aria-label="إزالة">×</button>
                </div>
            @endforeach
        </div>
        <button type="button" id="add-order-supply" class="orders-button order-add-design">+ مستلزم</button>
        <template id="order-supply-template">
            <div class="order-supply-row" data-supply-row>
                <label>الصنف<select data-supply-product name="supplies[__SUPPLY__][product_id]">@foreach($supplyProducts as $p)<option value="{{ $p->id }}" {!! $costOption($p) !!}>{{ $p->name }}</option>@endforeach</select></label>
                <label>الكمية<input type="number" name="supplies[__SUPPLY__][quantity]" value="1" min="1" required inputmode="numeric"></label>
                @can('orders.view_costs')<label>تكلفة الواحدة<input type="text" data-money data-supply-cost name="supplies[__SUPPLY__][unit_cost]" value="" inputmode="decimal" dir="ltr" placeholder="تلقائي"></label>@endcan
                <button type="button" class="order-remove-item" data-supply-remove aria-label="إزالة">×</button>
            </div>
        </template>
    </details>

    @can('orders.view_costs')
        @php $shippingPayment = $order->exists ? $order->transactions()->effective()->whereHas('category', fn ($q) => $q->where('key', 'shipping'))->first() : null; @endphp
        <details class="order-item-options mt-2" open>
            <summary>تكاليفك على الأوردر (شحن أراميكس والمطبعة) — مش بتظهر للعميل</summary>
            <div class="orders-fields order-customer-fields mt-2">
                <label>أراميكس أخدت مني شحن<input type="text" data-money name="actual_shipping" value="{{ old('actual_shipping', $shippingPayment ? \App\Support\Money::number($shippingPayment->amount_cents) : '') }}" inputmode="decimal" dir="ltr" placeholder="اكتبه لما تشحن"><small>اللي دفعته لأراميكس على الأوردر ده (مش اللي أخدته من العميل).</small></label>
                <x-ui.account-select name="shipping_account_id" label="الشحن مدفوع من" :value="$shippingPayment?->from_account_id" />
                <label>المطبعة<select name="print_supplier_id"><option value="">المطبعة الافتراضية</option>@foreach(\App\Models\Supplier::where('is_active', true)->where('type', 'print')->get() as $p)<option value="{{ $p->id }}" @selected(old('print_supplier_id', $order->print_supplier_id) == $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                @if($order->exists)
                    <div class="order-line-amount"><span>تكلفة الطباعة الحالية</span><output>{{ \App\Models\CustomerOrder::money((int) $order->print_cost_cents) }}</output><small>مجموع تكلفة كل كارت واستيكر في البنود.</small></div>
                @endif
            </div>
        </details>
    @endcan
</section>
