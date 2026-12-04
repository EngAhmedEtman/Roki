@extends('layouts.admin')
@section('title', 'الموظفون والرواتب')
@section('content')
    <x-ui.page-header title="الموظفون والرواتب" description="الراتب بيتصرف في أي وقت مع تحديد الشهر، والسلف بتتخصم من الراتب. العمولة بتستحق لما الطلب يتسلم وبتتصرف حسب ميعاد كل موظف.">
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
                <thead><tr><th>الموظف</th><th class="num">الراتب المتفق عليه</th><th class="num">عمولة مستحقة الآن</th><th class="num">عمولة لسه ماجاش ميعادها</th><th class="num">رصيد السلف</th><th class="num">عهدة نقدية</th><th class="actions"></th></tr></thead>
                <tbody>
                    @foreach($employees as $employee)
                        @php $advances = $balances->employeePosition($employee); $c = $commissions[$employee->id]; @endphp
                        <tr @class(['is-muted' => ! $employee->is_active])>
                            <td class="cell-main"><span class="cell-title">{{ $employee->name }} @unless($employee->is_active)<x-ui.badge tone="neutral">موقوف</x-ui.badge>@endunless</span><span class="cell-sub"><bdi>{{ $employee->phone ?: '—' }}</bdi> · {{ $employee->commissionLabel() }}@if($employee->commission_type !== 'none') · {{ \App\Models\Employee::COMMISSION_SCHEDULES[$employee->commission_schedule] ?? '' }}@endif</span></td>
                            <td data-label="الراتب" class="num"><x-ui.money :cents="$employee->monthly_salary_cents ?? 0" /></td>
                            <td data-label="عمولة مستحقة" class="num">@if($c['due'])<span class="font-bold text-success"><x-ui.money :cents="$c['due']" /></span>@else<span class="text-muted">—</span>@endif<span class="cell-sub">اتصرف <x-ui.money :cents="$c['paid']" /> من <x-ui.money :cents="$c['earned']" /></span></td>
                            <td data-label="لسه ماجاش ميعادها" class="num">@if($c['upcoming'])<x-ui.money :cents="$c['upcoming']" />@if($c['next_due_on'])<span class="cell-sub">تستحق {{ \Carbon\Carbon::parse($c['next_due_on'])->format('d/m') }}</span>@endif @else<span class="text-muted">—</span>@endif @if($c['unpaid'] < 0)<span class="cell-sub text-danger">اتصرف زيادة <x-ui.money :cents="-$c['unpaid']" /></span>@endif</td>
                            <td data-label="رصيد السلف" class="num @if($advances > 0) text-warning @endif"><x-ui.money :cents="$advances" /></td>
                            <td data-label="العهدة" class="num">
                                @if($employee->account)<a class="link" href="{{ route('admin.accounts.show', $employee->account) }}"><x-ui.money :cents="$accountBalances[$employee->account->id] ?? 0" /></a>@else — @endif
                            </td>
                            <td class="actions">
                                @can('salaries.pay')
                                    @if($c['unpaid'] > 0)<button type="button" class="btn btn-soft btn-sm" data-modal-open="commission-pay" data-title="صرف عمولة {{ $employee->name }}" data-action="{{ route('admin.employees.commission', $employee) }}" data-fill="{{ json_encode(['amount' => \App\Support\Money::number($c['due'] ?: $c['unpaid'])]) }}"><i data-lucide="percent"></i>عمولة</button>@endif
                                    <button type="button" class="btn btn-soft btn-sm" data-modal-open="tx-salary" data-fill="{{ json_encode(['employee_id' => $employee->id, 'amount' => \App\Support\Money::number($employee->monthly_salary_cents ?? 0) ?: '']) }}"><i data-lucide="banknote"></i>راتب</button>
                                @endcan
                                <details class="menu">
                                    <summary class="btn btn-ghost btn-icon btn-sm" aria-label="المزيد"><i data-lucide="ellipsis-vertical"></i></summary>
                                    <div class="menu__list">
                                        @can('salaries.pay')<button type="button" data-modal-open="tx-employee-advance" data-fill="{{ json_encode(['employee_id' => $employee->id]) }}"><i data-lucide="hand-coins"></i>صرف سلفة</button>@endcan
                                        @can('salaries.pay')@if($c['upcoming'] > 0)<button type="button" data-modal-open="commission-pay" data-title="صرف عمولة {{ $employee->name }} قبل ميعادها" data-action="{{ route('admin.employees.commission', $employee) }}" data-fill="{{ json_encode(['amount' => \App\Support\Money::number($c['unpaid'])]) }}"><i data-lucide="fast-forward"></i>صرف كل العمولة قبل ميعادها</button>@endif @endcan
                                        <a href="{{ route('admin.orders.index', ['sales_employee_id' => $employee->id]) }}"><i data-lucide="clipboard-list"></i>طلباته</a>
                                        <a href="{{ route('admin.transactions', ['employee_id' => $employee->id]) }}"><i data-lucide="list"></i>كل حركاته</a>
                                        @can('employees.manage')<button type="button" data-modal-open="employee-form" data-title="تعديل {{ $employee->name }}" data-action="{{ route('admin.employees.update', $employee) }}" data-fill="{{ json_encode(['name' => $employee->name, 'phone' => $employee->phone, 'salary' => \App\Support\Money::number($employee->monthly_salary_cents ?? 0), 'hired_on' => $employee->hired_on?->format('Y-m-d'), 'is_active' => $employee->is_active ? '1' : '0', 'commission_type' => $employee->commission_type, 'commission_value' => \App\Support\Money::number((int) $employee->commission_value), 'commission_schedule' => $employee->commission_schedule]) }}"><i data-lucide="pencil"></i>تعديل البيانات</button>@endcan
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </x-ui.panel>

    <x-ui.panel title="سجل الرواتب والسلف والعمولات" flush>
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
                <x-ui.select name="commission_type" label="العمولة" :options="\App\Models\Employee::COMMISSION_TYPES" value="none" />
                <div class="field" data-depends="commission_type" data-depends-value="fixed,percent">
                    <label class="field__label" for="commission-value">قيمة العمولة<span class="req">*</span></label>
                    <div class="input-group"><input id="commission-value" name="commission_value" inputmode="decimal" dir="ltr" placeholder="مثلاً 20 أو 2.5"><span class="input-group__addon">ج.م أو %</span></div>
                    <span class="field__hint">مبلغ ثابت بالجنيه لكل طلب، أو نسبة % من قيمة الطلب بعد الخصم ومن غير الشحن.</span>
                </div>
                <div data-depends="commission_type" data-depends-value="fixed,percent">
                    <x-ui.select name="commission_schedule" label="ميعاد صرف العمولة" :options="\App\Models\Employee::COMMISSION_SCHEDULES" value="monthly" hint="العمولة بتستحق بعد تسليم الطلب، وتقدر تصرفها بدري في أي وقت." />
                </div>
            </div>
        </x-ui.modal>
    @endcan
    @can('salaries.pay')
        <x-ui.modal id="commission-pay" title="صرف عمولة" description="بتتسجل مصروف «عمولات الموظفين» على الموظف، وبتنزل من رصيد الحساب." icon="percent" tone="success" size="sm" :action="route('admin.employees.commission', 0)" submit="صرف">
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" data-idempotency>
            <div class="form-grid form-grid--1">
                <x-ui.money-input name="amount" label="المبلغ" />
                <x-ui.account-select name="from_account_id" label="اتدفع من" required />
                <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="\App\Support\CairoDate::today()" required />
                <x-ui.input name="notes" label="ملاحظة" maxlength="3000" />
            </div>
        </x-ui.modal>
    @endcan
@endpush
