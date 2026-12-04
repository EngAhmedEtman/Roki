{{--
    Ledger rows. Optional: $account (show signed amounts + running balance for that account).
    Reverse / correct actions open the shared modals from finance.partials.ledger-modals.
--}}
@php $account = $account ?? null; @endphp
@if($rows->isEmpty())
    <x-ui.empty title="لا توجد حركات" text="جرّب تغيير الفترة أو الفلاتر." icon="receipt-text" />
@else
<x-ui.table>
    <thead>
        <tr>
            <th>التاريخ</th>
            <th>العملية</th>
            <th>{{ $account ? 'الطرف الآخر' : 'من ← إلى' }}</th>
            <th class="num">المبلغ</th>
            @if($account)<th class="num">الرصيد</th>@endif
            <th>بواسطة</th>
            <th class="actions"><span class="sr-only">إجراءات</span></th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
            @php
                $muted = $row->reversed_at || $row->reversal_of_id;
                $party = $row->partner?->name ?? $row->employee?->name ?? $row->supplier?->name;
                $canFix = ! $row->reversed_at && ! $row->reversal_of_id && ! $row->customer_order_id && ! $row->courier_settlement_id && ! $row->custody_count_id;
                $in = $account && $row->to_account_id === $account->id;
            @endphp
            <tr @class(['is-muted' => $muted])>
                <td data-label="التاريخ" class="whitespace-nowrap">{{ $row->occurred_on->format('d/m/Y') }}</td>
                <td data-label="العملية" class="cell-main">
                    <span class="cell-title">{{ __('finance.types.'.$row->type) }}@if($row->category) · {{ $row->category->name }}@endif</span>
                    @if($row->reversed_at)<x-ui.badge tone="danger">معكوسة</x-ui.badge>@endif
                    @if($row->reversal_of_id)<x-ui.badge tone="neutral">قيد عكسي</x-ui.badge>@endif
                    <span class="cell-sub">
                        @if($party){{ $party }} · @endif
                        @if($row->customer_order_id)<a class="link" href="{{ route('admin.orders.show', $row->customer_order_id) }}">طلب #{{ $row->customer_order_id }}</a> · @endif
                        @if($row->period_month && in_array($row->type, ['salary', 'advance_deduction'], true))عن {{ $row->period_month }} · @endif
                        {{ \Illuminate\Support\Str::limit($row->notes, 80) }}
                    </span>
                </td>
                <td data-label="{{ $account ? 'الطرف الآخر' : 'من ← إلى' }}">
                    @if($account)
                        {{ ($in ? $row->fromAccount?->name : $row->toAccount?->name) ?? '—' }}
                    @else
                        {{ $row->fromAccount?->name ?? '—' }} <span class="text-muted">←</span> {{ $row->toAccount?->name ?? '—' }}
                    @endif
                </td>
                <td data-label="المبلغ" class="num">
                    @if($account)
                        <x-ui.money :cents="$in ? $row->amount_cents : -$row->amount_cents" signed :class="$in ? 'amount-in' : 'amount-out'" />
                    @else
                        <x-ui.money :cents="$row->amount_cents" />
                    @endif
                </td>
                @if($account)<td data-label="الرصيد" class="num"><x-ui.money :cents="$row->running_cents" /></td>@endif
                <td data-label="بواسطة"><span class="text-muted">{{ $row->creator?->name ?? 'النظام' }}</span></td>
                <td class="actions">
                    @if($row->receipt_path)
                        <a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.receipts', $row) }}" target="_blank" title="الإيصال" aria-label="الإيصال"><i data-lucide="paperclip"></i></a>
                    @endif
                    @can('transactions.reverse')
                        @if($canFix)
                            <details class="menu">
                                <summary class="btn btn-ghost btn-icon btn-sm" aria-label="إجراءات"><i data-lucide="ellipsis-vertical"></i></summary>
                                <div class="menu__list">
                                    <button type="button" data-modal-open="ledger-replace" data-action="{{ route('admin.transactions.replace', $row) }}" data-fill="{{ json_encode(['amount' => \App\Support\Money::number($row->amount_cents), 'occurred_on' => $row->occurred_on->format('Y-m-d')]) }}"><i data-lucide="pencil"></i>تصحيح المبلغ أو التاريخ</button>
                                    <button type="button" class="is-danger" data-modal-open="ledger-reverse" data-action="{{ route('admin.transactions.reverse', $row) }}"><i data-lucide="undo-2"></i>إلغاء (عكس) العملية</button>
                                </div>
                            </details>
                        @endif
                    @endcan
                </td>
            </tr>
        @endforeach
    </tbody>
</x-ui.table>
@endif
@if(method_exists($rows, 'links') && $rows->hasPages())
    <div class="pagination-wrap">{{ $rows->links() }}</div>
@endif
@once
    @can('transactions.reverse')
        @push('modals')
            @include('admin.finance.partials.ledger-modals')
        @endpush
    @endcan
@endonce
