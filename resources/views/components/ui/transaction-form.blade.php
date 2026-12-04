{{--
    One finance entry as a modal dialog posting to admin.finance.record.
    partner / employee / supplier / account fix that field; otherwise a select is shown
    so one modal per page can serve every row (rows prefill it with data-fill).
--}}
@props([
    'type',
    'id' => null,
    'title' => null,
    'description' => null,
    'icon' => null,
    'tone' => 'primary',
    'partner' => null,
    'employee' => null,
    'supplier' => null,
    'account' => null,
    'openOn' => null,
])
@php
    $id ??= 'tx-'.str_replace('_', '-', $type);
    $meta = [
        'expense' => ['تسجيل مصروف', 'receipt', 'danger'],
        'partner_paid_expense' => ['مصروف دفعه شريك من جيبه', 'hand-coins', 'warning'],
        'other_income' => ['تسجيل إيراد آخر', 'badge-dollar-sign', 'success'],
        'transfer' => ['تحويل بين الحسابات', 'arrow-left-right', 'info'],
        'partner_contribution' => ['مساهمة شريك', 'piggy-bank', 'success'],
        'partner_withdrawal' => ['مسحوبات شريك', 'wallet', 'warning'],
        'partner_settlement' => ['تسوية بين الشريكين', 'handshake', 'violet'],
        'salary' => ['صرف راتب', 'banknote', 'primary'],
        'employee_advance' => ['صرف سلفة', 'hand-coins', 'warning'],
        'supplier_payment' => ['دفع لمورد', 'truck', 'primary'],
        'opening_balance' => ['رصيد افتتاحي', 'flag', 'neutral'],
    ][$type] ?? ['عملية مالية', 'wallet', 'primary'];
    $title ??= $meta[0];
    $icon ??= $meta[1];
    $tone = $tone === 'primary' ? $meta[2] : $tone;
    $mine = old('_modal') === $id;
    $val = fn ($key, $default = null) => $mine ? old($key, $default) : $default;
    $needsFrom = in_array($type, ['expense', 'transfer', 'partner_withdrawal', 'salary', 'employee_advance', 'supplier_payment'], true);
    $needsTo = in_array($type, ['other_income', 'transfer', 'partner_contribution', 'opening_balance'], true);
    $needsPartner = in_array($type, ['partner_paid_expense', 'partner_contribution', 'partner_withdrawal', 'partner_settlement'], true);
    $needsEmployee = in_array($type, ['salary', 'employee_advance'], true);
    $isExpense = in_array($type, ['expense', 'partner_paid_expense'], true);
    $hidden = ['courier_fee', 'transfer_fee', 'custody_shortage', 'custody_surplus', 'courier_surplus', 'salaries', 'commissions'];
    $categories = in_array($type, ['expense', 'partner_paid_expense', 'other_income'], true)
        ? \App\Models\LedgerCategory::where('is_active', true)->where('kind', $type === 'other_income' ? 'income' : 'expense')
            ->where(fn ($q) => $q->whereNull('key')->orWhereNotIn('key', $hidden))->orderBy('id')->get()
        : collect();
    $adsId = $categories->firstWhere('key', 'ads')?->id;
    $partners = $needsPartner ? \App\Models\Partner::where('is_active', true)->orderBy('id')->get() : collect();
    $employees = $needsEmployee && ! $employee ? \App\Models\Employee::where('is_active', true)->orderBy('name')->get() : collect();
    $suppliers = $type === 'supplier_payment' && ! $supplier ? \App\Models\Supplier::where('is_active', true)->orderBy('name')->get() : collect();
@endphp
<x-ui.modal :id="$id" :title="$title" :description="$description" :icon="$icon" :tone="$tone" :action="route('admin.finance.record')" :files="$isExpense" :open-on="$openOn" submit="حفظ العملية" {{ $attributes }}>
    <input type="hidden" name="type" value="{{ $type }}">
    <input type="hidden" name="idempotency_key" value="{{ $mine ? old('idempotency_key') : (string) \Illuminate\Support\Str::uuid() }}" data-idempotency>
    @if($partner)<input type="hidden" name="partner_id" value="{{ $partner }}">@endif
    @if($employee)<input type="hidden" name="employee_id" value="{{ $employee }}">@endif
    @if($supplier)<input type="hidden" name="supplier_id" value="{{ $supplier }}">@endif

    <div class="form-grid">
        @if($needsPartner && ! $partner)
            <x-ui.select name="partner_id" :label="$type === 'partner_settlement' ? 'الشريك اللي هيدفع' : 'الشريك'" :options="$partners->pluck('name', 'id')" :value="$val('partner_id')" placeholder="اختر الشريك" required />
        @endif
        @if($type === 'partner_settlement')
            <x-ui.select name="counter_partner_id" label="الشريك المستلم" :options="$partners->pluck('name', 'id')" :value="$val('counter_partner_id')" placeholder="اختر الشريك" required />
        @endif
        @if($needsEmployee && ! $employee)
            <x-ui.select name="employee_id" label="الموظف" :options="$employees->pluck('name', 'id')" :value="$val('employee_id')" placeholder="اختر الموظف" required />
        @endif
        @if($type === 'supplier_payment' && ! $supplier)
            <x-ui.select name="supplier_id" label="المورد" :options="$suppliers->pluck('name', 'id')" :value="$val('supplier_id')" placeholder="اختر المورد" required />
        @endif

        <x-ui.money-input name="amount" :label="$type === 'salary' ? 'صافي المصروف' : 'المبلغ'" :value="$val('amount')" required />
        <x-ui.input type="date" name="occurred_on" label="التاريخ" :value="$val('occurred_on', \App\Support\CairoDate::today())" required />

        @if($needsFrom)
            <x-ui.account-select name="from_account_id" :label="$type === 'transfer' ? 'من حساب' : 'اتدفع من'" :value="$val('from_account_id')" required />
        @endif
        @if($needsTo)
            @if($account)
                <input type="hidden" name="to_account_id" value="{{ $account }}">
            @else
                <x-ui.account-select name="to_account_id" :label="$type === 'transfer' ? 'إلى حساب' : ($type === 'partner_contribution' ? 'اتحط في حساب' : 'اتحصل في')" :value="$val('to_account_id')" :required="$type !== 'partner_contribution'" :placeholder="$type === 'partner_contribution' ? 'بدون حساب' : 'اختر الحساب'" :hint="$type === 'partner_contribution' ? 'سيبه فاضي لو المساهمة اتصرفت مباشرة.' : null" />
            @endif
        @endif

        @if($categories->isNotEmpty())
            <x-ui.select name="ledger_category_id" label="البند" :options="$categories->pluck('name', 'id')" :value="$val('ledger_category_id')" placeholder="اختر البند" required />
        @endif
        @if($isExpense)
            <div @if($adsId) data-depends="ledger_category_id" data-depends-value="{{ $adsId }}" @endif>
                <x-ui.select name="platform" label="منصة الإعلان" :options="['facebook' => 'فيسبوك', 'instagram' => 'إنستجرام', 'tiktok' => 'تيك توك', 'google' => 'جوجل', 'other' => 'أخرى']" :value="$val('platform')" placeholder="غير محدد" />
            </div>
            <x-ui.input name="customer_order_id" label="رقم طلب مرتبط" :value="$val('customer_order_id')" inputmode="numeric" dir="ltr" hint="اختياري — لو المصروف يخص طلب معين." />
        @endif

        @if($type === 'transfer')
            <x-ui.money-input name="fee" label="رسوم التحويل" :value="$val('fee')" :required="false" hint="تتسجل مصروف «عمولات تحويل» على حساب التحويل." />
        @endif
        @if($type === 'salary')
            <x-ui.input type="month" name="period_month" label="عن شهر" :value="$val('period_month', now('Africa/Cairo')->format('Y-m'))" required />
            <x-ui.money-input name="deduction" label="خصم من السلف" :value="$val('deduction')" :required="false" hint="يتخصم من رصيد سلف الموظف." />
        @endif
        @if($type === 'partner_contribution')
            @can('users.manage')
                <label class="check span-full"><input type="checkbox" name="is_opening" value="1" @checked($val('is_opening'))> صافي مساهمة افتتاحي (قبل بداية النظام) بدون حساب</label>
            @endcan
        @endif
        @if($isExpense)
            <x-ui.input type="file" name="receipt" label="صورة الإيصال" accept="image/jpeg,image/png,image/webp" span />
        @endif
        <x-ui.textarea name="notes" label="ملاحظات" :value="$val('notes')" maxlength="5000" />
        @if($type === 'transfer')
            <output class="callout tone-info span-full" data-transfer-preview aria-live="polite" hidden></output>
        @endif
    </div>
    <x-slot:footer>
        <button type="submit" class="btn btn-primary" data-submit><i data-lucide="check"></i>حفظ</button>
        <button type="submit" class="btn btn-outline" name="add_another" value="1">حفظ وإضافة آخر</button>
        <button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button>
    </x-slot:footer>
</x-ui.modal>
