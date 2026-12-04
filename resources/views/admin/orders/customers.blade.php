@extends('layouts.admin')
@section('title', 'العملاء')
@section('content')
    <x-ui.page-header title="العملاء" description="كل عميل وطلباته — العميل بيتسجل تلقائياً من رقم التليفون." />

    <x-ui.filters>
        <x-ui.input name="q" label="بحث" :value="request('q')" placeholder="الاسم أو رقم التليفون" />
    </x-ui.filters>

    <x-ui.panel :title="'العملاء ('.number_format($customers->total()).')'" flush>
        @if($customers->isEmpty())
            <x-ui.empty title="لا يوجد عملاء" icon="users" />
        @else
            <x-ui.table>
                <thead><tr><th>العميل</th><th class="num">عدد الطلبات</th><th class="num">إجمالي المشتريات</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($customers as $customer)
                        <tr>
                            <td class="cell-main"><a class="cell-title" href="{{ route('admin.customers.show', $customer) }}">{{ $customer->name }}</a><span class="cell-sub"><bdi>{{ $customer->phone }}</bdi></span></td>
                            <td data-label="الطلبات" class="num">{{ number_format($customer->orders_count) }} @if($customer->orders_count > 1)<x-ui.badge tone="success" plain>متكرر</x-ui.badge>@endif</td>
                            <td data-label="الإجمالي" class="num"><x-ui.money :cents="$customer->orders_sum_total_cents ?? 0" /></td>
                            <td class="actions"><a class="btn btn-ghost btn-icon btn-sm" href="{{ route('admin.customers.show', $customer) }}" aria-label="عرض"><i data-lucide="chevron-left"></i></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            @if($customers->hasPages())<div class="pagination-wrap">{{ $customers->links() }}</div>@endif
        @endif
    </x-ui.panel>
@endsection
