<x-ui.modal id="ledger-reverse" title="إلغاء العملية" description="بيتسجل قيد عكسي للعملية وكل اللي اتسجل معاها (زي رسوم التحويل). السجل الأصلي بيفضل موجود." icon="undo-2" tone="danger" size="sm" :action="route('admin.transactions.reverse', 0)" submit="تأكيد الإلغاء" submit-tone="danger">
    <div class="form-grid form-grid--1">
        <x-ui.input name="reason" label="سبب الإلغاء" required maxlength="3000" placeholder="مثال: اتسجلت مرتين" />
    </div>
</x-ui.modal>
<x-ui.modal id="ledger-replace" title="تصحيح العملية" description="بيتعكس القيد القديم وبيتسجل قيد جديد بالقيمة الصحيحة." icon="pencil" size="sm" :action="route('admin.transactions.replace', 0)" submit="حفظ التصحيح">
    <input type="hidden" name="idempotency_key" value="{{ old('_modal') === 'ledger-replace' ? old('idempotency_key') : (string) \Illuminate\Support\Str::uuid() }}">
    <div class="form-grid">
        <x-ui.money-input name="amount" label="المبلغ الصحيح" />
        <x-ui.input type="date" name="occurred_on" label="التاريخ" required />
        <x-ui.input name="reason" label="سبب التصحيح" required maxlength="3000" span />
    </div>
</x-ui.modal>
