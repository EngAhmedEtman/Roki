<x-ui.panel title="إعدادات التشغيل والطباعة" description="تكلفة الطباعة الافتراضية بتتحط على كل كارت أو استيكر جديد في الطلب، وتقدر تعدّلها في الطلب نفسه." icon="printer" class="mt-6 max-w-4xl">
    <form method="post" action="{{ route('admin.finance.settings') }}" id="finance-settings-form">
        @csrf
        <div class="form-grid">
            <x-ui.money-input name="card_print_cost" label="تكلفة طباعة الكارت" :value="\App\Support\Money::number((int) ($settings['card_print_cost_cents'] ?? 0))" />
            <x-ui.money-input name="sticker_print_cost" label="تكلفة طباعة الاستيكر" :value="\App\Support\Money::number((int) ($settings['sticker_print_cost_cents'] ?? 0))" :required="false" />
            <x-ui.select name="default_print_supplier_id" label="المطبعة الافتراضية" :options="\App\Models\Supplier::where('type', 'print')->where('is_active', true)->pluck('name', 'id')" :value="$settings['default_print_supplier_id'] ?? ''" placeholder="بدون" hint="فاتورة الطباعة بتتسجل عليها تلقائياً." />
            <x-ui.select name="default_courier_account_id" label="حساب أراميكس" :options="\App\Models\Account::where('type', 'courier')->where('is_active', true)->pluck('name', 'id')" :value="$settings['default_courier_account_id'] ?? ''" placeholder="الافتراضي" />
            <x-ui.input type="number" name="courier_aging_warn_days" label="نبّهني لو أراميكس متأخرة أكتر من (يوم)" :value="$settings['courier_aging_warn_days'] ?? 5" min="1" max="365" required />
        </div>
    </form>
    <x-slot:footer>
        <span></span>
        <button class="btn btn-primary" form="finance-settings-form"><i data-lucide="save"></i>حفظ إعدادات التشغيل</button>
    </x-slot:footer>
</x-ui.panel>
