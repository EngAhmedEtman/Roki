@extends('layouts.admin')
@section('title', 'تحصيلات أراميكس')
@section('content')
    <x-ui.page-header title="تحصيلات أراميكس" description="الطلبات اللي اتسلمت وفلوسها لسه عند أراميكس. علّم الطلبات اللي وصل تحويلها واكتب المبلغ اللي وصل فعلاً — الفرق بيتسجل عمولة." />

    <div class="metrics">
        <x-ui.metric label="المستحق عند أراميكس" :cents="(int) $orders->sum('receivable')" icon="truck" tone="warning" />
        <x-ui.metric label="عدد الطلبات" :value="$orders->count()" icon="package" tone="info" />
        @php $oldest = $orders->first()?->delivered_on ? (int) $orders->first()->delivered_on->diffInDays(now('Africa/Cairo')->startOfDay(), true) : 0; @endphp
        <x-ui.metric label="أقدم مستحق" :value="$oldest.' يوم'" icon="clock" :tone="$oldest > 5 ? 'danger' : 'neutral'" />
    </div>

    <livewire:courier-settlement-form />

    <x-ui.panel title="سجل التسويات" icon="history" flush>
        @if($settlements->isEmpty())
            <x-ui.empty title="لا توجد تسويات بعد" icon="history" />
        @else
            <x-ui.table>
                <thead><tr><th>التاريخ</th><th>الطلبات</th><th class="num">وصلنا</th><th class="num">العمولة</th><th class="num">زيادة</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($settlements as $s)
                        <tr @class(['is-muted' => $s->reversed_at])>
                            <td data-label="التاريخ">{{ $s->occurred_on->format('d/m/Y') }} @if($s->reversed_at)<x-ui.badge tone="danger">معكوسة</x-ui.badge>@endif</td>
                            <td class="cell-main"><span class="text-muted">{{ $s->orders->pluck('code')->join('، ') }}</span></td>
                            <td data-label="وصلنا" class="num"><x-ui.money :cents="$s->received_cents" /></td>
                            <td data-label="العمولة" class="num"><x-ui.money :cents="$s->fee_cents" /></td>
                            <td data-label="زيادة" class="num"><x-ui.money :cents="$s->surplus_cents" /></td>
                            <td class="actions">
                                @can('courier.reverse')
                                    @if(! $s->reversed_at)<button type="button" class="btn btn-ghost btn-sm text-danger" data-modal-open="courier-reverse" data-action="{{ route('admin.courier.reverse', $s) }}"><i data-lucide="undo-2"></i>عكس</button>@endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            @if($settlements->hasPages())<div class="pagination-wrap">{{ $settlements->links() }}</div>@endif
        @endif
    </x-ui.panel>
@endsection
@push('modals')
    @can('courier.reverse')
        <x-ui.modal id="courier-reverse" title="عكس التسوية" description="الطلبات بترجع مستحقة عند أراميكس تاني." icon="undo-2" tone="danger" size="sm" :action="route('admin.courier.reverse', 0)" submit="تأكيد العكس" submit-tone="danger">
            <div class="form-grid form-grid--1"><x-ui.input name="reason" label="السبب" required maxlength="3000" /></div>
        </x-ui.modal>
    @endcan
@endpush
