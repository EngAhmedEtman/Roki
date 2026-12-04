@extends('layouts.admin')
@section('title', 'الموظفون والرواتب')
@section('content')
    <x-ui.page-header title="الموظفون والرواتب" description="الراتب بيتصرف في أي وقت مع تحديد الشهر، والسلف بتتخصم من الراتب.">
        @can('salaries.pay')
            <button type="button" class="btn btn-outline" data-modal-open="tx-employee-advance"><i data-lucide="hand-coins"></i>سلفة</button>
            <button type="button" class="btn btn-outline" data-modal-open="tx-salary"><i data-lucide="banknote"></i>صرف راتب</button>
        @endcan
        @can('employees.manage')<button type="button" class="btn btn-primary" data-modal-open="employee-form"><i data-lucide="user-plus"></i>موظف جديد</button>@endcan
    </x-ui.page-header>

    <x-ui.panel title="الموظفون" flush>
        @if($employees->isEmpty())
            <x-ui.empty title="لا يوجد موظفون" text="ضيف الموظف علشان يتعمل له حساب عهدة ومخزن عهدة تلقائياً." icon="users" />
        @else
            <x-ui.table>
                <thead><tr><th>الموظف</th><th class="num">الراتب المتفق عليه</th><th class="num">رصيد السلف</th><th class="num">عهدة نقدية</th><th>الحالة</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($employees as $employee)
                        @php $advances = $balances->employeePosition($employee); @endphp
                        <tr @class(['is-muted' => ! $employee->is_active])>
                            <td class="cell-main"><span class="cell-title">{{ $employee->name }}</span><span class="cell-sub"><bdi>{{ $employee->phone ?: '—' }}</bdi>@if($employee->hired_on) · من {{ $employee->hired_on->format('d/m/Y') }}@endif</span></td>
                            <td data-label="الراتب" class="num"><x-ui.money :cents="$employee->monthly_salary_cents ?? 0" /></td>
                            <td data-label="رصيد السلف" class="num @if($advances > 0) text-warning @endif"><x-ui.money :cents="$advances" /></td>
                            <td data-label="العهدة" class="num">
                                @if($employee->account)<a class="link" href="{{ route('admin.accounts.show', $employee->account) }}"><x-ui.money :cents="$accountBalances[$employee->account->id] ?? 0" /></a>@else — @endif
                            </td>
                            <td data-label="الحالة"><x-ui.badge :tone="$employee->is_active ? 'success' : 'neutral'">{{ $employee->is_active ? 'نشط' : 'موقوف' }}</x-ui.badge></td>
                            <td class="actions">
                                @can('salaries.pay')
                                    <button type="button" class="btn btn-soft btn-sm" data-modal-open="tx-salary" data-fill="{{ json_encode(['employee_id' => $employee->id, 'amount' => \App\Support\Money::number($employee->monthly_salary_cents ?? 0) ?: '']) }}"><i data-lucide="banknote"></i>راتب</button>
                                @endcan
                                <details class="menu">
                                    <summary class="btn btn-ghost btn-icon btn-sm" aria-label="المزيد"><i data-lucide="ellipsis-vertical"></i></summary>
                                    <div class="menu__list">
                                        @can('salaries.pay')<button type="button" data-modal-open="tx-employee-advance" data-fill="{{ json_encode(['employee_id' => $employee->id]) }}"><i data-lucide="hand-coins"></i>صرف سلفة</button>@endcan
                                        <a href="{{ route('admin.transactions', ['employee_id' => $employee->id]) }}"><i data-lucide="list"></i>كل حركاته</a>
                                        @can('employees.manage')<button type="button" data-modal-open="employee-form" data-title="تعديل {{ $employee->name }}" data-action="{{ route('admin.employees.update', $employee) }}" data-fill="{{ json_encode(['name' => $employee->name, 'phone' => $employee->phone, 'salary' => \App\Support\Money::number($employee->monthly_salary_cents ?? 0), 'hired_on' => $employee->hired_on?->format('Y-m-d'), 'is_active' => $employee->is_active ? '1' : '0']) }}"><i data-lucide="pencil"></i>تعديل البيانات</button>@endcan
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>

    <x-ui.panel title="سجل الرواتب والسلف" flush>
        @include('admin.finance.ledger-table')
    </x-ui.panel>
@endsection
@push('modals')
    @can('salaries.pay')
        <x-ui.transaction-form type="salary" description="لو في سلفة هتتخصم، اكتبها في «خصم من السلف»." />
        <x-ui.transaction-form type="employee_advance" />
    @endcan
    @can('employees.manage')
        <x-ui.modal id="employee-form" title="موظف جديد" description="بيتعمل له حساب عهدة نقدية ومخزن عهدة تلقائياً." icon="user-plus" :action="route('admin.employees.store')" submit="حفظ الموظف">
            <div class="form-grid">
                <x-ui.input name="name" label="الاسم" required maxlength="200" />
                <x-ui.input name="phone" label="الهاتف" maxlength="30" dir="ltr" inputmode="tel" />
                <x-ui.money-input name="salary" label="الراتب المتفق عليه" :required="false" hint="للمرجعية فقط — الصرف الفعلي من «صرف راتب»." />
                <x-ui.input type="date" name="hired_on" label="تاريخ الالتحاق" />
                <x-ui.select name="is_active" label="الحالة" :options="['1' => 'نشط', '0' => 'موقوف']" value="1" />
            </div>
        </x-ui.modal>
    @endcan
@endpush
