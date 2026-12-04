@extends('layouts.admin')
@section('title', 'سجل النشاط')
@section('content')
    <x-ui.page-header title="سجل النشاط" description="مين عمل إيه وإمتى — كل تعديل مهم بيتسجل هنا." />

    <x-ui.filters>
        <x-ui.select name="user_id" label="المستخدم" :options="$users" :value="request('user_id')" placeholder="الكل" />
        <x-ui.select name="action" label="نوع العملية" :options="$actions" :value="request('action')" placeholder="الكل" />
        <x-ui.input type="date" name="date" label="التاريخ" :value="request('date')" />
    </x-ui.filters>

    <x-ui.panel title="العمليات" flush>
        @if($logs->isEmpty())
            <x-ui.empty title="لا يوجد نشاط" icon="history" />
        @else
            <x-ui.table>
                <thead><tr><th>الوقت</th><th>المستخدم</th><th>العملية</th><th>التفاصيل</th></tr></thead>
                <tbody>
                    @foreach($logs as $log)
                        <tr>
                            <td data-label="الوقت" class="whitespace-nowrap">{{ $log->created_at->timezone('Africa/Cairo')->format('d/m/Y h:i A') }}</td>
                            <td data-label="المستخدم">{{ $log->user?->name ?? 'النظام' }}</td>
                            <td class="cell-main"><code class="text-xs" dir="ltr">{{ $log->action }}</code></td>
                            <td data-label="التفاصيل">
                                @if($log->changes)
                                    <details><summary class="link text-xs cursor-pointer">عرض</summary><pre class="json mt-2">{{ json_encode($log->changes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></details>
                                @else — @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            @if($logs->hasPages())<div class="pagination-wrap">{{ $logs->links() }}</div>@endif
        @endif
    </x-ui.panel>
@endsection
