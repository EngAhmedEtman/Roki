{{-- Add / edit account dialog. Edit buttons pass data-action, data-fill and data-title. --}}
<x-ui.modal id="account-form" title="إضافة حساب" description="كاش، فودافون كاش، إنستاباي أو بنك — ضيف أي عدد من الحسابات." icon="wallet" :action="route('admin.accounts.store')" submit="حفظ الحساب">
    <div class="form-grid">
        <x-ui.input name="name" label="اسم الحساب" required maxlength="200" placeholder="مثال: فودافون كاش — أحمد" />
        <x-ui.select name="type" label="النوع" :options="\App\Models\Account::TYPES" value="cash" required />
        <x-ui.input name="identifier" label="الرقم / المعرّف" maxlength="100" dir="ltr" placeholder="010…" />
        <x-ui.select name="partner_id" label="الشريك المسؤول" :options="\App\Models\Partner::pluck('name', 'id')" placeholder="بدون" hint="لو الكاش مع شريك معين." />
        <div class="span-full" data-depends="type" data-depends-value="custody">
            <x-ui.select name="employee_id" label="الموظف صاحب العهدة" :options="\App\Models\Employee::pluck('name', 'id')" placeholder="اختر الموظف" />
        </div>
        <x-ui.select name="is_active" label="الحالة" :options="['1' => 'نشط', '0' => 'موقوف']" value="1" />
        <div class="field justify-end">
            <label class="check"><input type="checkbox" name="allow_negative" value="1" @checked(old('allow_negative'))> السماح برصيد سالب</label>
        </div>
    </div>
</x-ui.modal>
