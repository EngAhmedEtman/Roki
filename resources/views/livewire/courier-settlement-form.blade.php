<div>
    <form wire:submit="save" class="grid grid-sidebar mb-4">
        <x-ui.panel title="الطلبات المستحقة" description="علّم الطلبات اللي التحويل ده بيغطيها." icon="list-checks" flush>
            @if($orders->isEmpty())
                <x-ui.empty title="مفيش مستحقات عند أراميكس" text="كل التحصيلات وصلت." icon="circle-check" />
            @else
                <x-ui.table>
                    <thead><tr><th style="width:44px"><span class="sr-only">اختيار</span></th><th>الطلب</th><th>اتسلم</th><th class="num">المستحق</th></tr></thead>
                    <tbody>
                        @foreach($orders as $order)
                            @php $age = (int) $order->delivered_on->diffInDays(now('Africa/Cairo')->startOfDay(), true); @endphp
                            <tr wire:key="receivable-{{ $order->id }}">
                                <td><input type="checkbox" class="rounded" style="width:18px;height:18px;color:var(--primary)" wire:model.live="selected" value="{{ $order->id }}" aria-label="اختيار {{ $order->code }}"></td>
                                <td class="cell-main"><a class="cell-title" href="{{ route('admin.orders.show', $order) }}">{{ $order->code }} · {{ $order->customer_name }}</a></td>
                                <td data-label="اتسلم">{{ $order->delivered_on->format('d/m/Y') }} <span @class(['cell-sub', 'text-danger' => $age > 5])>من {{ $age }} يوم</span></td>
                                <td data-label="المستحق" class="num"><x-ui.money :cents="$order->receivable" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
            @endif
        </x-ui.panel>

        @can('courier.settle')
            <x-ui.panel title="تسجيل تحويل أراميكس" icon="banknote" tone="success">
                <div class="form-grid form-grid--1">
                    <div class="field">
                        <label class="field__label" for="courier-received">المبلغ اللي وصل<span class="req">*</span></label>
                        <div class="input-group"><input id="courier-received" wire:model.live.debounce.300ms="received" inputmode="decimal" dir="ltr" required placeholder="0"><span class="input-group__addon">ج.م</span></div>
                    </div>
                    <div class="field">
                        <label class="field__label" for="courier-account">وصل على حساب<span class="req">*</span></label>
                        <select id="courier-account" wire:model="account" required><option value="">اختر الحساب</option>@foreach(\App\Models\Account::where('is_active', true)->where('type', '!=', 'courier')->orderBy('sort_order')->get() as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    </div>
                    <div class="field">
                        <label class="field__label" for="courier-date">التاريخ<span class="req">*</span></label>
                        <input id="courier-date" type="date" wire:model="date" required>
                    </div>
                </div>
                <dl class="summary-list mt-4" aria-live="polite">
                    <div><dt>المتوقع للطلبات المختارة</dt><dd><x-ui.money :cents="$expected" /></dd></div>
                    <div><dt>العمولة (الفرق)</dt><dd class="text-danger"><x-ui.money :cents="max(0, $expected - $receivedCents)" /></dd></div>
                    @if($receivedCents > $expected)<div><dt>زيادة</dt><dd class="text-success"><x-ui.money :cents="$receivedCents - $expected" /></dd></div>@endif
                </dl>
                @if($expected > 0 && abs($expected - $receivedCents) * 10 > $expected)
                    <div class="callout tone-warning mt-3">الفرق أكبر من 10% — راجع المبلغ والطلبات قبل التأكيد.</div>
                @endif
                @if($receivedCents > $expected && $expected > 0)
                    <label class="check mt-3"><input type="checkbox" wire:model="confirmSurplus"> أأكد تسجيل الزيادة كإيراد</label>
                @endif
                @if($errors->any())<div class="callout tone-danger mt-3" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
                <x-slot:footer>
                    <button class="btn btn-primary btn-block" wire:loading.attr="disabled"><i data-lucide="check"></i><span wire:loading.remove>تسجيل التحويل</span><span wire:loading>جاري الحفظ…</span></button>
                </x-slot:footer>
            </x-ui.panel>
        @endcan
    </form>
</div>
