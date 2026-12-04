@extends('layouts.admin')
@section('title', $own ? 'عهدتي' : 'عهد الموظفين')
@php
    $statusLabels = ['pending' => ['بانتظار الاعتماد', 'warning'], 'approved' => ['معتمد', 'success'], 'rejected' => ['مرفوض', 'danger']];
    $first = $employees->first();
@endphp
@section('content')
    <x-ui.page-header :title="$own ? 'عهدتي' : 'عهد الموظفين'" :description="$own ? 'الفلوس والمنتجات اللي معاك للتوصيل — سجّل مصروفاتك وسلّم النقدية من هنا.' : 'نقدية ومنتجات كل موظف، والجرد والتسليمات المنتظرة اعتمادك.'">
        @if($own)
            <button type="button" class="btn btn-outline" data-modal-open="custody-remit"><i data-lucide="hand-coins"></i>سلّمت نقدية</button>
            <button type="button" class="btn btn-primary" data-modal-open="custody-expense"><i data-lucide="receipt"></i>مصروف من عهدتي</button>
        @else
            @can('inventory.transfer')<a class="btn btn-outline" href="{{ route('admin.stock.transfer.create') }}"><i data-lucide="package"></i>تسليم منتجات</a>@endcan
            @can('transfers.create')<a class="btn btn-primary" href="{{ route('admin.transfers', ['new' => 1]) }}"><i data-lucide="arrow-left-right"></i>تسليم نقدية</a>@endcan
        @endif
    </x-ui.page-header>

    @php $pendingRemit = $remittances->where('status', 'pending'); @endphp
    @if(! $own && ($pendingRemit->isNotEmpty() || $counts->where('status', 'pending')->isNotEmpty()))
        <div class="callout tone-warning mb-4"><strong>في انتظار اعتمادك:</strong> {{ $pendingRemit->count() }} تسليم نقدية و{{ $counts->where('status', 'pending')->count() }} جرد.</div>
    @endif

    @foreach($employees as $employee)
        @php
            $cash = $employee->account ? (int) ($accountBalances[$employee->account->id] ?? 0) : 0;
            $items = $employee->stockLocation ? ($stock[$employee->stockLocation->id] ?? collect()) : collect();
            $assigned = $orders[$employee->id] ?? collect();
            $value = $items->map(fn ($qty, $id) => max(0, $qty) * (int) ($products[$id]->cost_cents ?? 0))->sum();
        @endphp
        <x-ui.panel :title="$employee->name" :description="$employee->is_active ? null : 'موقوف'" icon="briefcase" tone="neutral">
            <x-slot:actions>
                @if($employee->account)
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-open="custody-count-cash" data-fill="{{ json_encode(['account_id' => $employee->account->id, 'amount' => \App\Support\Money::number($cash)]) }}"><i data-lucide="calculator"></i>جرد النقدية</button>
                @endif
                @if($employee->stockLocation)
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-open="custody-count-stock-{{ $employee->id }}"><i data-lucide="clipboard-check"></i>جرد المنتجات</button>
                @endif
                @if(! $own && $employee->account)<a class="btn btn-ghost btn-sm" href="{{ route('admin.accounts.show', $employee->account) }}"><i data-lucide="file-text"></i>كشف</a>@endif
            </x-slot:actions>
            <div class="metrics" style="margin-bottom:14px">
                <x-ui.metric label="نقدية العهدة" :cents="$cash" icon="wallet" tone="success" />
                <x-ui.metric label="أصناف معاه" :value="$items->filter(fn ($q) => $q > 0)->count()" icon="package" tone="info" />
                @can('inventory.view_costs')<x-ui.metric label="قيمة المنتجات" :cents="$value" icon="coins" tone="violet" />@endcan
                <x-ui.metric label="طلبات مسندة له" :value="$assigned->count()" icon="truck" tone="warning" />
            </div>
            <div class="grid grid-2">
                <div>
                    <h3 class="text-xs font-bold text-slate-500 mb-2">المنتجات في العهدة</h3>
                    @if($items->isEmpty())
                        <p class="text-sm text-muted">مفيش منتجات معاه.</p>
                    @else
                        <div class="list-rows" style="border:1px solid var(--line); border-radius:10px">
                            @foreach($items as $productId => $qty)
                                <div><span>{{ $allProducts[$productId] ?? '—' }}</span><strong @class(['text-danger' => $qty < 0])>{{ number_format($qty) }} {{ $products[$productId]->unit ?? '' }}</strong></div>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div>
                    <h3 class="text-xs font-bold text-slate-500 mb-2">الطلبات المسندة (لسه ماتسلمتش)</h3>
                    @if($assigned->isEmpty())
                        <p class="text-sm text-muted">مفيش طلبات مفتوحة.</p>
                    @else
                        <div class="list-rows" style="border:1px solid var(--line); border-radius:10px">
                            @foreach($assigned as $order)
                                <a class="list-row" href="{{ route('admin.orders.show', $order) }}"><span><strong>{{ $order->code }}</strong> · {{ $order->customer_name }}</span><span class="text-xs">يحصّل <x-ui.money :cents="$order->balance_cents" /></span></a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </x-ui.panel>

        @push('modals')
            @if($employee->stockLocation)
                <x-ui.modal :id="'custody-count-stock-'.$employee->id" :title="'جرد منتجات '.$employee->name" description="اكتب الكمية الفعلية. الفروقات بتتطبق بعد اعتماد المدير." icon="clipboard-check" :action="route('admin.custody.count')" submit="إرسال للاعتماد">
                    <input type="hidden" name="kind" value="stock">
                    <input type="hidden" name="stock_location_id" value="{{ $employee->stockLocation->id }}">
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <div class="form-grid">
                        @forelse($products as $product)
                            @continue(! ($items[$product->id] ?? 0) && ! $product->is_active)
                            <x-ui.input type="number" :name="'counts['.$product->id.']'" :label="$product->name" :value="$items[$product->id] ?? 0" min="0" :hint="'بالنظام: '.($items[$product->id] ?? 0).' '.$product->unit" />
                        @empty
                            <p class="text-muted span-full">لا توجد أصناف مخزنية.</p>
                        @endforelse
                        <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
                        <x-ui.input name="notes" label="ملاحظات" maxlength="3000" />
                    </div>
                </x-ui.modal>
            @endif
        @endpush
    @endforeach

    @if($own && $transactions->isNotEmpty())
        <x-ui.panel title="حركات عهدتك" flush>
            <x-ui.table>
                <thead><tr><th>التاريخ</th><th>العملية</th><th class="num">المبلغ</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($transactions as $t)
                        @php $in = $t->to_account_id === $first->account->id; @endphp
                        <tr @class(['is-muted' => $t->reversed_at || $t->reversal_of_id])>
                            <td data-label="التاريخ">{{ $t->occurred_on->format('d/m/Y') }}</td>
                            <td class="cell-main"><span class="cell-title">{{ __('finance.types.'.$t->type) }}@if($t->category) · {{ $t->category->name }}@endif</span><span class="cell-sub">{{ $in ? 'من '.($t->fromAccount?->name ?? '—') : 'إلى '.($t->toAccount?->name ?? '—') }} {{ $t->notes ? '· '.$t->notes : '' }}</span></td>
                            <td data-label="المبلغ" class="num"><x-ui.money :cents="$in ? $t->amount_cents : -$t->amount_cents" signed :class="$in ? 'amount-in' : 'amount-out'" /></td>
                            <td class="actions">@if($t->receipt_path)<a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.custody.receipt', $t) }}" target="_blank" aria-label="الإيصال"><i data-lucide="paperclip"></i></a>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </x-ui.panel>
    @endif

    <div class="grid grid-2 mt-4">
        <x-ui.panel title="تسليمات النقدية" icon="hand-coins" tone="success" flush>
            @if($remittances->isEmpty())
                <x-ui.empty title="لا توجد تسليمات" icon="hand-coins" />
            @else
                <div class="list-rows">
                    @foreach($remittances as $remit)
                        <div>
                            <span><strong>{{ $remit->fromAccount?->name }}</strong> ← {{ $remit->toAccount?->name }}<span class="cell-sub"><x-ui.money :cents="$remit->amount_cents" /> · {{ $remit->created_at?->timezone('Africa/Cairo')->format('d/m/Y') }}</span></span>
                            <span class="flex items-center gap-2">
                                <x-ui.badge :tone="$statusLabels[$remit->status][1] ?? 'neutral'">{{ $statusLabels[$remit->status][0] ?? $remit->status }}</x-ui.badge>
                                @can('custody.approve')
                                    @if($remit->status === 'pending')
                                        <form method="post" action="{{ route('admin.custody.receive', $remit) }}" class="flex gap-1" data-confirm="تأكيد؟">@csrf
                                            <button class="btn btn-success btn-sm" name="action" value="approve">استلمت</button>
                                            <button class="btn btn-danger-soft btn-sm" name="action" value="reject">رفض</button>
                                        </form>
                                    @endif
                                @endcan
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.panel>

        <x-ui.panel title="سجل الجرد" icon="clipboard-check" tone="warning" flush>
            @if($counts->isEmpty())
                <x-ui.empty title="لا يوجد جرد" icon="clipboard-check" />
            @else
                <div class="list-rows">
                    @foreach($counts as $count)
                        <div>
                            <span>
                                <strong>{{ $count->account?->name ?? $count->location?->name }}</strong> · {{ $count->kind === 'cash' ? 'نقدية' : 'منتجات' }} · {{ $count->occurred_on->format('d/m/Y') }}
                                <span class="cell-sub">
                                    @if($count->kind === 'cash')
                                        المتوقع <x-ui.money :cents="$count->expected['cents'] ?? 0" /> · الفعلي <x-ui.money :cents="$count->counted['cents'] ?? 0" /> · الفرق <x-ui.money :cents="$count->difference_cents" signed />
                                    @else
                                        @foreach($count->counted as $id => $qty)@php $expected = (int) ($count->expected[$id] ?? 0); @endphp @if($expected !== (int) $qty){{ $allProducts[$id] ?? '—' }}: {{ $expected }} ← {{ $qty }}@unless($loop->last)، @endunless @endif @endforeach
                                    @endif
                                </span>
                            </span>
                            <span class="flex items-center gap-2">
                                <x-ui.badge :tone="$statusLabels[$count->status][1] ?? 'neutral'">{{ $statusLabels[$count->status][0] ?? $count->status }}</x-ui.badge>
                                @can('custody.approve')
                                    @if($count->status === 'pending')
                                        <button type="button" class="btn btn-soft btn-sm" data-modal-open="custody-approve" data-action="{{ route('admin.custody.approve', $count) }}" data-fill="{{ json_encode(['action' => 'approve']) }}">مراجعة</button>
                                    @endif
                                @endcan
                            </span>
                        </div>
                    @endforeach
                </div>
                @if($counts->hasPages())<div class="pagination-wrap">{{ $counts->links() }}</div>@endif
            @endif
        </x-ui.panel>
    </div>
@endsection
@push('modals')
    <x-ui.modal id="custody-count-cash" title="جرد النقدية" description="اكتب المبلغ اللي معاك فعلاً. الفرق بيتسجل بعد الاعتماد." icon="calculator" size="sm" :action="route('admin.custody.count')" submit="إرسال للاعتماد">
        <input type="hidden" name="kind" value="cash">
        <input type="hidden" name="account_id" value="{{ $first?->account?->id }}">
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <div class="form-grid form-grid--1">
            <x-ui.money-input name="amount" label="النقدية الفعلية" />
            <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
            <x-ui.input name="notes" label="ملاحظات" maxlength="3000" />
        </div>
    </x-ui.modal>
    @can('custody.approve')
        <x-ui.modal id="custody-approve" title="مراجعة الجرد" icon="clipboard-check" size="sm" :action="route('admin.custody.approve', 0)" submit="تأكيد">
            <div class="form-grid form-grid--1">
                <x-ui.select name="action" label="الإجراء" :options="['approve' => 'اعتماد الفروقات', 'advance' => 'تسجيل عجز النقدية كسلفة على الموظف', 'reject' => 'رفض الجرد']" value="approve" />
                <x-ui.input name="reason" label="ملاحظة" required maxlength="3000" />
            </div>
        </x-ui.modal>
    @endcan
    @if($own)
        <x-ui.modal id="custody-expense" title="مصروف من عهدتي" icon="receipt" tone="danger" :action="route('admin.custody.expense')" files open-on="new=expense" submit="حفظ المصروف">
            <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'custody-expense' ? old('idempotency_key') : (string) \Illuminate\Support\Str::uuid() }}">
            <div class="form-grid">
                <x-ui.money-input name="amount" label="المبلغ" />
                <x-ui.select name="ledger_category_id" label="البند" :options="$expenseCategories" required />
                <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
                <x-ui.input type="file" name="receipt" label="صورة الإيصال" accept="image/jpeg,image/png,image/webp" />
                <x-ui.textarea name="notes" label="ملاحظات" maxlength="3000" />
            </div>
        </x-ui.modal>
        <x-ui.modal id="custody-remit" title="سلّمت نقدية" description="المبلغ بيفضل في عهدتك لحد ما المستلم يأكد." icon="hand-coins" size="sm" :action="route('admin.custody.remit')" submit="طلب تأكيد الاستلام">
            <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'custody-remit' ? old('idempotency_key') : (string) \Illuminate\Support\Str::uuid() }}">
            <div class="form-grid form-grid--1">
                <x-ui.money-input name="amount" label="المبلغ" />
                <x-ui.select name="account_id" label="سلّمته لحساب" :options="$receiveAccounts" placeholder="اختر الحساب" required />
                <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
            </div>
        </x-ui.modal>
    @endif
@endpush
