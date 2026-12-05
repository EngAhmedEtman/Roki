{{-- Order money, actions and profitability. Rendered in the side column of the order page. --}}
@php
    $payments = $order->transactions()->with(['toAccount', 'fromAccount', 'creator'])->whereIn('type', ['order_payment', 'courier_receivable', 'deposit_refund'])->orderBy('id')->get();
    $open = ! $order->delivered_on && ! $order->cancelled_at;
@endphp
<x-ui.panel title="الدفعات" icon="wallet" tone="success" flush>
    <x-slot:actions>
        @can('orders.payments')
            @if($open)<button type="button" class="btn btn-soft btn-sm" data-modal-open="order-payment"><i data-lucide="plus"></i>دفعة</button>@endif
        @endcan
    </x-slot:actions>
    @if($payments->isEmpty())
        <x-ui.empty title="مفيش دفعات" text="العربون والتحصيل بيظهروا هنا." icon="wallet" />
    @else
        <div class="list-rows">
            @foreach($payments as $payment)
                <div @class(['text-muted' => $payment->reversed_at])>
                    <span>
                        <strong>{{ __('finance.types.'.$payment->type) }}</strong> @if($payment->reversed_at)<x-ui.badge tone="danger">معكوسة</x-ui.badge>@endif
                        <span class="cell-sub">{{ $payment->occurred_on->format('d/m/Y') }} · {{ ($payment->toAccount ?? $payment->fromAccount)?->name }} · {{ $payment->creator?->name }}</span>
                    </span>
                    <span class="flex items-center gap-1">
                        <x-ui.money :cents="$payment->type === 'deposit_refund' ? -$payment->amount_cents : $payment->amount_cents" />
                        @can('transactions.reverse')
                            @if(! $payment->reversed_at && $payment->type === 'order_payment' && $open)
                                <button type="button" class="btn btn-ghost btn-icon btn-sm" title="عكس أو نقل الدفعة" aria-label="عكس أو نقل الدفعة" data-modal-open="order-payment-reverse" data-action="{{ route('admin.orders.payment.reverse', [$order, $payment]) }}"><i data-lucide="undo-2"></i></button>
                            @endif
                        @endcan
                    </span>
                </div>
            @endforeach
        </div>
    @endif
</x-ui.panel>

@can('orders.status')
    <x-ui.panel title="حالة الطلب" icon="list-checks">
        <p class="text-xs text-muted mb-3">«جاهز» بيخصم المنتجات من المخزن. «تم التسليم» بيسجل الباقي على أراميكس أو عهدة الموظف أو حساب الاستلام.</p>
        <div class="flex flex-wrap gap-2">
            @if($open)
                @unless(in_array($order->status, ['ready', 'shipped'], true))<button type="button" class="btn btn-outline btn-sm" data-modal-open="order-status" data-title="تجهيز الطلب" data-fill="{{ json_encode(['status' => 'ready']) }}"><i data-lucide="package-check"></i>جاهز</button>@endunless
                @if($order->status !== 'shipped')<button type="button" class="btn btn-outline btn-sm" data-modal-open="order-status" data-title="تم الشحن" data-fill="{{ json_encode(['status' => 'shipped']) }}"><i data-lucide="truck"></i>اتشحن</button>@endif
                <button type="button" class="btn btn-success btn-sm" data-modal-open="order-status" data-title="تم التسليم" data-fill="{{ json_encode(['status' => 'delivered']) }}"><i data-lucide="circle-check"></i>اتسلّم</button>
                <button type="button" class="btn btn-danger-soft btn-sm" data-modal-open="order-status" data-title="إلغاء الطلب" data-fill="{{ json_encode(['status' => 'cancelled']) }}"><i data-lucide="x"></i>إلغاء</button>
            @else
                @can('orders.revert_delivery')<button type="button" class="btn btn-outline btn-sm" data-modal-open="order-status" data-title="عكس التسليم" data-fill="{{ json_encode(['status' => 'revert']) }}"><i data-lucide="undo-2"></i>عكس التسليم</button>@endcan
            @endif
        </div>
    </x-ui.panel>
@endcan

@can('orders.view_costs')
    @php
        $finance = app(\App\Services\Orders\OrderFinanceService::class);
        $profit = $finance->profitability($order);
        $courierCost = $finance->courierCost($order);
        $kinds = \App\Models\CustomerOrderItem::KINDS;
    @endphp
    <x-ui.panel :title="'ربح الأوردر'.($order->delivered_on ? '' : ' — تقديري')" icon="trending-up" tone="violet">
        @can('orders.edit_costs')
            <x-slot:actions><button type="button" class="btn btn-soft btn-sm" data-modal-open="order-costs"><i data-lucide="pencil"></i>تعديل التكاليف</button></x-slot:actions>
        @endcan
        @if($profit['missing'])<div class="callout tone-warning mb-3">فيه {{ $profit['missing'] }} بند من غير تكلفة — الربح هنا أكبر من الحقيقي. @can('orders.edit_costs')<button type="button" class="link" data-modal-open="order-costs">اكتب التكلفة</button>@endcan</div>@endif
        @if($order->delivery_method === 'aramex' && ! $courierCost && ! $order->courier_cost_cents)<div class="callout tone-warning mb-3">شحن أراميكس لسه ماتكتبش على الأوردر ده.</div>@endif
        @if($order->delivered_on && $order->salesEmployee && $order->salesEmployee->commission_type !== 'none' && ! $profit['commission'])<div class="callout tone-warning mb-3">الأوردر ده اتسلم قبل ما تتحدد نسبة {{ $order->salesEmployee->name }}، فعمولته اتحسبت صفر. لو عايزها تتحسب افتح "تعديل" واحفظ.</div>@endif
        @if(! $courierCost && $order->courier_cost_cents)<div class="callout tone-info mb-3">شحن متوقع {{ \App\Support\Money::number($order->courier_cost_cents) }} ج.م — هيتخصم من {{ $order->courierCostAccount?->name ?? 'الحساب' }} لما تعلّم الأوردر "اتشحن".</div>@endif
        <div class="order-cost-lines">
            @foreach($order->items as $item)
                <div @class(['is-missing' => $item->unit_cost_cents === null])>
                    <span><strong>{{ $item->title }}</strong><small>{{ $kinds[$item->kind] ?? 'منتج' }} · {{ $item->quantity }} × بيع {{ \App\Support\Money::number($item->unit_price_cents) }} · {{ $item->unit_cost_cents === null ? 'مفيش تكلفة' : 'تكلفة '.\App\Support\Money::number($item->unit_cost_cents) }}</small></span>
                    @if($item->unit_cost_cents !== null)<x-ui.money :cents="$item->quantity * ($item->unit_price_cents - $item->unit_cost_cents)" />@else<span class="text-danger text-xs">اكتب التكلفة</span>@endif
                </div>
            @endforeach
        </div>
        <dl class="summary-list">
            <div><dt>العميل بيدفع (شامل الشحن)</dt><dd><x-ui.money :cents="$profit['revenue']" /></dd></div>
            @php
                $seller = $order->salesEmployee;
                $commissionLabel = '− عمولة الموظف'.($seller ? ' ('.$seller->name.' · '.($seller->commission_type === 'none' ? 'مالوش نسبة' : $seller->commissionLabel()).($order->delivered_on ? '' : ' — هتتثبت وقت التسليم').')' : '');
            @endphp
            @foreach(['products' => '− تكلفة المنتجات', 'printing' => '− الطباعة (كروت واستيكرات)', 'supplies' => '− مستلزمات التغليف', 'direct' => '− شركة الشحن ومصروفات الأوردر', 'commission' => $commissionLabel] as $key => $label)
                @if($profit[$key] || in_array($key, ['products', 'direct'], true) || ($key === 'commission' && $seller))<div><dt>{{ $label }}</dt><dd><x-ui.money :cents="$profit[$key]" /></dd></div>@endif
            @endforeach
            <div class="is-total"><dt>= ربح الأوردر</dt><dd @class(['text-danger' => $profit['profit'] < 0, 'text-success' => $profit['profit'] > 0])><x-ui.money :cents="$profit['profit']" /></dd></div>
        </dl>
    </x-ui.panel>
@endcan

<x-ui.panel title="رسائل واتساب" icon="message-circle" tone="success">
    @php $message = 'تأكيد طلب '.$order->code.' — الإجمالي '.\App\Support\Money::number($order->total_cents).' ج.م.، العربون '.\App\Support\Money::number($order->paid_cents).'، والباقي '.\App\Support\Money::number($order->balance_cents); @endphp
    <div class="flex flex-wrap gap-2">
        <a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="{{ $order->whatsapp_url.'?text='.rawurlencode($message) }}"><i data-lucide="send"></i>رسالة التأكيد</a>
        @if($order->aramex_code)<a class="btn btn-outline btn-sm" target="_blank" rel="noopener" href="{{ $order->whatsapp_url.'?text='.rawurlencode('كود أراميكس لطلبك '.$order->code.': '.$order->aramex_code) }}"><i data-lucide="truck"></i>رسالة الشحن</a>@endif
    </div>
</x-ui.panel>

@push('modals')
    @can('orders.payments')
        <x-ui.modal id="order-payment" title="تسجيل دفعة" :description="'المتبقي على العميل: '.\App\Support\Money::number($order->balance_cents, true).' ج.م'" icon="wallet" tone="success" size="sm" :action="route('admin.orders.payment', $order)" submit="حفظ الدفعة">
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <div class="form-grid form-grid--1">
                <x-ui.money-input name="amount" label="المبلغ" :value="$order->balance_cents > 0 ? \App\Support\Money::number($order->balance_cents) : ''" />
                <x-ui.account-select name="account_id" label="اتحوّل على" required receive />
                <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
            </div>
        </x-ui.modal>
    @endcan
    @can('transactions.reverse')
        <x-ui.modal id="order-payment-reverse" title="عكس أو نقل دفعة" description="لو اخترت حساب جديد، الدفعة بتتنقل له بنفس المبلغ." icon="undo-2" tone="warning" size="sm" :action="route('admin.orders.payment.reverse', [$order, 0])" submit="تأكيد">
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <div class="form-grid form-grid--1">
                <x-ui.input name="reason" label="السبب" required maxlength="3000" />
                <x-ui.account-select name="account_id" label="انقلها لحساب (اختياري)" placeholder="بدون — عكس فقط" receive />
            </div>
        </x-ui.modal>
    @endcan
    @can('orders.edit_costs')
        <x-ui.modal id="order-costs" title="تكاليف الأوردر" description="اكتب مكلفك كام في كل بند. التعديل مسموح في أي وقت حتى بعد التسليم." icon="calculator" :action="route('admin.orders.costs', $order)" submit="حفظ التكاليف">
            <div class="cost-edit-list">
                @foreach($order->items as $item)
                    <label class="cost-edit-row">
                        <span><strong>{{ $item->title }}</strong><small>{{ \App\Models\CustomerOrderItem::KINDS[$item->kind] ?? 'منتج' }} · {{ $item->quantity }} × بيع {{ \App\Support\Money::number($item->unit_price_cents) }} ج.م</small></span>
                        <input type="text" data-money inputmode="decimal" dir="ltr" name="items[{{ $item->id }}]" value="{{ $item->unit_cost_cents === null ? '' : \App\Support\Money::number($item->unit_cost_cents) }}" placeholder="مكلفني كام" aria-label="تكلفة القطعة — {{ $item->title }}">
                    </label>
                @endforeach
                @foreach($order->supplies()->with('product')->get() as $supply)
                    <label class="cost-edit-row">
                        <span><strong>{{ $supply->product?->name }}</strong><small>مستلزم · {{ $supply->quantity }} قطعة</small></span>
                        <input type="text" data-money inputmode="decimal" dir="ltr" name="supplies[{{ $supply->id }}]" value="{{ $supply->unit_cost_cents === null ? '' : \App\Support\Money::number($supply->unit_cost_cents) }}" placeholder="تكلفة الواحدة" aria-label="تكلفة {{ $supply->product?->name }}">
                    </label>
                @endforeach
            </div>
            @if($order->delivery_method === 'aramex')
                <div class="form-grid mt-3">
                    <x-ui.money-input name="courier_cost" label="شركة الشحن هتاخد / أخدت مني" :value="$order->courier_cost_cents ? \App\Support\Money::number($order->courier_cost_cents) : ''" :required="false" :hint="app(\App\Services\Orders\OrderFinanceService::class)->hasShipped($order) ? 'الأوردر اتشحن: التعديل بيتسجل على الحساب.' : 'مش هيتخصم غير لما الأوردر يتشحن.'" />
                    <x-ui.account-select name="courier_cost_account_id" label="من حساب" :value="$order->courier_cost_account_id" placeholder="اختر الحساب" />
                </div>
            @endif
            <p class="text-xs text-muted mt-3">التكلفة هنا للأوردر ده بس ومش مربوطة بصفحة المنتجات. البند الفاضي بيفضل "من غير تكلفة".</p>
        </x-ui.modal>
    @endcan
    @can('orders.status')
        <x-ui.modal id="order-status" title="تغيير الحالة" icon="list-checks" size="sm" :action="route('admin.orders.status', $order)" submit="تأكيد" confirm="تأكيد الحالة وآثارها المالية والمخزنية؟">
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="status" value="ready">
            <div class="form-grid form-grid--1">
                <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
                <div data-depends="status" data-depends-value="delivered,cancelled">
                    <x-ui.account-select name="account_id" label="حساب التحصيل أو رد العربون" :with-courier="true" receive placeholder="حسب طريقة التسليم" hint="عند التسليم: سيبه فاضي لأراميكس أو عهدة الموظف." />
                </div>
                @if($order->delivery_method === 'aramex')
                    @can('orders.edit_costs')
                        <div data-depends="status" data-depends-value="shipped,delivered" class="form-grid form-grid--1">
                            <x-ui.money-input name="courier_cost" label="أراميكس أخدت منك شحن كام على الأوردر ده؟" :value="$order->courier_cost_cents ? \App\Support\Money::number($order->courier_cost_cents) : ''" :required="false" hint="بيتخصم دلوقتي من الحساب اللي تختاره. سيبه فاضي لو لسه مش عارف." />
                            <x-ui.account-select name="courier_cost_account_id" label="دفعته من" :value="$order->courier_cost_account_id" placeholder="اختر الحساب" />
                        </div>
                    @endcan
                @endif
                <div data-depends="status" data-depends-value="cancelled">
                    <x-ui.select name="deposit" label="العربون" :options="['refund' => 'يترد للعميل', 'forfeit' => 'غير مسترد (إيراد)']" value="refund" />
                </div>
                <div data-depends="status" data-depends-value="cancelled,revert">
                    <x-ui.input name="reason" label="السبب" maxlength="3000" />
                </div>
            </div>
        </x-ui.modal>
    @endcan
@endpush
