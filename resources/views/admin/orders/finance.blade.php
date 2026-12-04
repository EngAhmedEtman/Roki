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
    @php $profit = app(\App\Services\Orders\OrderFinanceService::class)->profitability($order); @endphp
    <x-ui.panel :title="'ربحية الطلب'.($order->delivered_on ? '' : ' — تقديري')" icon="trending-up" tone="violet">
        <dl class="summary-list">
            @foreach(['revenue' => 'العميل بيدفع (شامل الشحن)', 'products' => 'تكلفة المنتجات', 'supplies' => 'مستلزمات التغليف', 'printing' => 'الطباعة (كروت واستيكرات)', 'direct' => 'شحن أراميكس ومصروفات الأوردر', 'commission' => 'عمولة الموظف'] as $key => $label)
                <div><dt>{{ $label }}</dt><dd><x-ui.money :cents="$profit[$key]" /></dd></div>
            @endforeach
            <div class="is-total"><dt>صافي ربح الطلب</dt><dd @class(['text-danger' => $profit['profit'] < 0, 'text-success' => $profit['profit'] > 0])><x-ui.money :cents="$profit['profit']" /></dd></div>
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
                    @can('orders.view_costs')
                        @php $courierCost = app(\App\Services\Orders\OrderFinanceService::class)->courierCost($order); @endphp
                        <div data-depends="status" data-depends-value="shipped,delivered" class="form-grid form-grid--1">
                            <x-ui.money-input name="courier_cost" label="أراميكس أخدت منك شحن كام على الأوردر ده؟" :value="$courierCost ? \App\Support\Money::number($courierCost->amount_cents) : ''" :required="false" hint="اللي دفعته إنت لأراميكس، مش اللي العميل دفعه. سيبه فاضي لو لسه مش عارف." />
                            <x-ui.account-select name="courier_cost_account_id" label="دفعته من" :value="$courierCost?->from_account_id" placeholder="اختر الحساب" />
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
