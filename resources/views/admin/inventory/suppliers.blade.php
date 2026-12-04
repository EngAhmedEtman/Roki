@extends('layouts.admin')
@section('title', 'الموردون')
@php $types = ['goods' => 'بضاعة', 'print' => 'مطبعة', 'other' => 'آخر']; @endphp
@section('content')
    <x-ui.page-header title="الموردون" description="موردين البضاعة والمطبعة — المستحق لكل مورد = فواتيره − اللي اتدفع له.">
        @can('suppliers.pay')<button type="button" class="btn btn-outline" data-modal-open="tx-supplier-payment"><i data-lucide="hand-coins"></i>دفع لمورد</button>@endcan
        @can('inventory.manage')<button type="button" class="btn btn-primary" data-modal-open="supplier-form"><i data-lucide="plus"></i>مورد جديد</button>@endcan
    </x-ui.page-header>

    <div class="metrics">
        <x-ui.metric label="إجمالي المستحق للموردين" :cents="$balances->filter(fn ($b) => $b > 0)->sum()" icon="scale" tone="warning" />
        <x-ui.metric label="إجمالي الفواتير" :cents="(int) $billed->sum()" icon="file-text" tone="neutral" />
        <x-ui.metric label="إجمالي المدفوع" :cents="(int) $paid->sum()" icon="hand-coins" tone="success" />
    </div>

    <x-ui.panel title="الموردون" flush>
        @if($suppliers->isEmpty())
            <x-ui.empty title="لا يوجد موردون" text="ضيف المطبعة وموردين الشوكولاتة والتغليف." icon="truck" />
        @else
            <x-ui.table>
                <thead><tr><th>المورد</th><th>النوع</th><th class="num">الفواتير</th><th class="num">المدفوع</th><th class="num">المستحق</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($suppliers as $supplier)
                        @php $balance = $balances[$supplier->id] ?? 0; @endphp
                        <tr @class(['is-muted' => ! $supplier->is_active])>
                            <td class="cell-main"><a class="cell-title" href="{{ route('admin.suppliers.show', $supplier) }}">{{ $supplier->name }}</a><span class="cell-sub"><bdi>{{ $supplier->phone ?: '—' }}</bdi></span></td>
                            <td data-label="النوع"><x-ui.badge :tone="$supplier->type === 'print' ? 'violet' : 'info'" plain>{{ $types[$supplier->type] ?? $supplier->type }}</x-ui.badge></td>
                            <td data-label="الفواتير" class="num"><x-ui.money :cents="(int) ($billed[$supplier->id] ?? 0)" /></td>
                            <td data-label="المدفوع" class="num"><x-ui.money :cents="(int) ($paid[$supplier->id] ?? 0)" /></td>
                            <td data-label="المستحق" class="num"><x-ui.money :cents="$balance" :class="$balance > 0 ? 'text-warning' : ''" /></td>
                            <td class="actions">
                                @can('suppliers.pay')
                                    @if($balance > 0)<button type="button" class="btn btn-soft btn-sm" data-modal-open="tx-supplier-payment" data-fill="{{ json_encode(['supplier_id' => $supplier->id, 'amount' => \App\Support\Money::number($balance)]) }}">دفع</button>@endif
                                @endcan
                                <details class="menu">
                                    <summary class="btn btn-ghost btn-icon btn-sm" aria-label="المزيد"><i data-lucide="ellipsis-vertical"></i></summary>
                                    <div class="menu__list">
                                        <a href="{{ route('admin.suppliers.show', $supplier) }}"><i data-lucide="file-text"></i>كشف الحساب</a>
                                        @can('inventory.manage')<button type="button" data-modal-open="supplier-form" data-title="تعديل {{ $supplier->name }}" data-action="{{ route('admin.suppliers.update', $supplier) }}" data-fill="{{ json_encode(['name' => $supplier->name, 'phone' => $supplier->phone, 'type' => $supplier->type, 'is_active' => $supplier->is_active ? '1' : '0', 'notes' => $supplier->notes]) }}"><i data-lucide="pencil"></i>تعديل</button>@endcan
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>
@endsection
@push('modals')
    @can('suppliers.pay')<x-ui.transaction-form type="supplier_payment" />@endcan
    @can('inventory.manage')
        <x-ui.modal id="supplier-form" title="مورد جديد" icon="truck" :action="route('admin.suppliers.store')" submit="حفظ المورد" open-on="new">
            <div class="form-grid">
                <x-ui.input name="name" label="الاسم" required maxlength="200" />
                <x-ui.input name="phone" label="الهاتف" maxlength="30" dir="ltr" inputmode="tel" />
                <x-ui.select name="type" label="النوع" :options="$types" value="goods" required />
                <x-ui.select name="is_active" label="الحالة" :options="['1' => 'نشط', '0' => 'موقوف']" value="1" />
                <x-ui.textarea name="notes" label="ملاحظات" maxlength="2000" />
            </div>
        </x-ui.modal>
    @endcan
@endpush
