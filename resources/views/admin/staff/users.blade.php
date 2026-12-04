@extends('layouts.admin')
@section('title', 'المستخدمون')
@section('content')
    <x-ui.page-header title="المستخدمون" description="كل مستخدم بدور يحدد صلاحياته. اربط حساب الموظف أو الشريك بالمستخدم بتاعه.">
        <a class="btn btn-outline" href="{{ route('admin.roles.index') }}"><i data-lucide="shield-check"></i>الأدوار والصلاحيات</a>
        <button type="button" class="btn btn-primary" data-modal-open="user-form"><i data-lucide="user-plus"></i>مستخدم جديد</button>
    </x-ui.page-header>

    <x-ui.panel title="المستخدمون" flush>
        <x-ui.table>
            <thead><tr><th>المستخدم</th><th>الدور</th><th>مرتبط بـ</th><th>الحالة</th><th class="actions"></th></tr></thead>
            <tbody>
                @foreach($users as $member)
                    @php
                        $employee = $employees->firstWhere('user_id', $member->id);
                        $partner = $partners->firstWhere('user_id', $member->id);
                    @endphp
                    <tr @class(['is-muted' => ! $member->is_active])>
                        <td class="cell-main"><span class="cell-title">{{ $member->name }}</span><span class="cell-sub" dir="ltr" style="text-align:start">{{ $member->email }}</span></td>
                        <td data-label="الدور"><x-ui.badge :tone="$member->role?->key === 'owner' ? 'primary' : 'neutral'">{{ $member->role?->name ?? 'بدون دور' }}</x-ui.badge></td>
                        <td data-label="مرتبط بـ">{{ $employee ? 'موظف: '.$employee->name : ($partner ? 'شريك: '.$partner->name : '—') }}</td>
                        <td data-label="الحالة"><x-ui.badge :tone="$member->is_active ? 'success' : 'neutral'">{{ $member->is_active ? 'نشط' : 'موقوف' }}</x-ui.badge></td>
                        <td class="actions">
                            <button type="button" class="btn btn-ghost btn-sm" data-modal-open="user-form" data-title="تعديل {{ $member->name }}" data-action="{{ route('admin.users.update', $member) }}" data-fill="{{ json_encode(['name' => $member->name, 'email' => $member->email, 'phone' => $member->phone, 'role_id' => $member->role_id, 'is_active' => $member->is_active ? '1' : '0', 'employee_id' => $employee?->id, 'partner_id' => $partner?->id]) }}"><i data-lucide="pencil"></i>تعديل</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    </x-ui.panel>
@endsection
@push('modals')
    <x-ui.modal id="user-form" title="مستخدم جديد" icon="user-plus" :action="route('admin.users.store')" submit="حفظ">
        <div class="form-grid">
            <x-ui.input name="name" label="الاسم" required maxlength="200" />
            <x-ui.input type="email" name="email" label="البريد (للدخول)" required dir="ltr" />
            <x-ui.input name="phone" label="الهاتف" maxlength="30" dir="ltr" />
            <x-ui.select name="role_id" label="الدور" :options="$roles->pluck('name', 'id')" required />
            <x-ui.input type="password" name="password" label="كلمة مرور مؤقتة" minlength="10" autocomplete="new-password" hint="10 حروف على الأقل. سيبها فاضية في التعديل لو مش هتغيرها." />
            <x-ui.select name="is_active" label="الحالة" :options="['1' => 'نشط', '0' => 'موقوف']" value="1" />
            <x-ui.select name="employee_id" label="ربط بموظف" :options="$employees->pluck('name', 'id')" placeholder="بدون" hint="الموظف بيشوف عهدته وطلباته بس." />
            <x-ui.select name="partner_id" label="ربط بشريك" :options="$partners->pluck('name', 'id')" placeholder="بدون" />
        </div>
    </x-ui.modal>
@endpush
