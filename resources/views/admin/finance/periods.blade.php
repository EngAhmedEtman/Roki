@extends('layouts.admin')
@section('title', 'قفل الشهور')
@section('content')
    <x-ui.page-header title="قفل الشهور" description="بعد قفل الشهر مينفعش تتسجل أو تتعدل فيه أي عملية مالية.">
        <button type="button" class="btn btn-primary" data-modal-open="period-form" data-fill="{{ json_encode(['action' => 'lock']) }}"><i data-lucide="lock"></i>قفل شهر</button>
    </x-ui.page-header>

    <x-ui.panel title="الشهور المقفولة" flush>
        @if($locks->isEmpty())
            <x-ui.empty title="مفيش شهور مقفولة" text="اقفل الشهر بعد ما تراجع حساباته." icon="lock-open" />
        @else
            <x-ui.table>
                <thead><tr><th>الشهر</th><th>السبب</th><th>تاريخ القفل</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($locks as $lock)
                        <tr>
                            <td class="cell-main"><span class="cell-title"><bdi>{{ $lock->month }}</bdi></span> <x-ui.badge tone="warning">مقفول</x-ui.badge></td>
                            <td data-label="السبب">{{ $lock->notes }}</td>
                            <td data-label="التاريخ">{{ $lock->created_at?->timezone('Africa/Cairo')->format('d/m/Y') }}</td>
                            <td class="actions">
                                @can('periods.unlock')
                                    <button type="button" class="btn btn-ghost btn-sm" data-modal-open="period-form" data-title="فتح شهر {{ $lock->month }}" data-fill="{{ json_encode(['month' => $lock->month, 'action' => 'unlock']) }}"><i data-lucide="lock-open"></i>فتح</button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>
@endsection
@push('modals')
    <x-ui.modal id="period-form" title="قفل شهر" icon="lock" size="sm" :action="route('admin.periods.store')" submit="تأكيد">
        <div class="form-grid form-grid--1">
            <x-ui.input type="month" name="month" label="الشهر" :value="now('Africa/Cairo')->subMonthNoOverflow()->format('Y-m')" required />
            <x-ui.select name="action" label="الإجراء" :options="auth()->user()->can('periods.unlock') ? ['lock' => 'قفل', 'unlock' => 'فتح'] : ['lock' => 'قفل']" value="lock" />
            <x-ui.input name="notes" label="السبب / ملاحظة" required maxlength="2000" />
        </div>
    </x-ui.modal>
@endpush
