<x-ui.modal id="simple-item-picker" title="إضافة صنف" size="md" class="simple-accounts simple-picker simple-line-editor">
    <form id="simple-line-editor" data-no-lock>
        <div class="simple-line-types" role="group" aria-label="نوع الصنف">
            <button type="button" data-line-kind="card" aria-pressed="true"><i data-lucide="rectangle-horizontal" aria-hidden="true"></i>كارت</button>
            <button type="button" data-line-kind="sticker" aria-pressed="false"><i data-lucide="sticker" aria-hidden="true"></i>استيكر</button>
            <button type="button" data-line-kind="stock" aria-pressed="false"><i data-lucide="package" aria-hidden="true"></i>من الستوك</button>
        </div>
        <p class="simple-line-legacy" data-line-legacy hidden></p>
        <section data-line-stock hidden aria-label="أصناف الستوك اليدوي">
            <div class="simple-stock-selected" data-stock-selected hidden><strong data-stock-name></strong><button type="button" class="btn btn-ghost btn-sm" data-stock-change>تغيير الصنف</button></div>
            <div data-stock-browser>
                <div class="simple-picker-toolbar"><div class="field"><label class="sr-only" for="simple-catalog-search">بحث في الستوك</label><input id="simple-catalog-search" type="search" placeholder="ابحث في أصناف الستوك…" autocomplete="off"></div><button type="button" class="btn btn-outline btn-sm" data-catalog-add>صنف جديد</button></div>
                <div class="simple-picker-grid" data-catalog-grid></div>
                <p data-catalog-empty class="field__hint" hidden>لا توجد أصناف مطابقة.</p>
            </div>
        </section>
        <div class="simple-line-entry">
            <div class="simple-editor-image">
                <label class="simple-editor-photo" for="simple-line-image">
                    <input type="file" id="simple-line-image" accept="image/jpeg,image/png,image/webp" class="sr-only">
                    <img data-editor-image alt="معاينة تصميم الصنف" hidden>
                    <span data-editor-photo-empty><i data-lucide="image-plus" aria-hidden="true"></i>صورة التصميم<small>اختياري</small></span>
                    <span class="simple-photo-change" data-editor-photo-change hidden>تغيير الصورة</span>
                </label>
                <button type="button" class="btn btn-ghost btn-sm" data-editor-remove-image hidden>حذف الصورة</button>
            </div>
            <div class="simple-line-numbers">
                <div class="field"><label class="field__label" for="simple-line-quantity">الكمية <span class="req">*</span></label><input id="simple-line-quantity" inputmode="numeric" dir="ltr" value="1" required></div>
                <div class="field"><label class="field__label" for="simple-line-price">سعر الوحدة <span class="req">*</span></label><div class="simple-line-price"><input id="simple-line-price" data-money inputmode="decimal" dir="ltr" placeholder="0" required><span>ج.م</span></div></div>
                <div class="simple-line-preview"><span>إجمالي الصنف</span><strong data-editor-total aria-live="polite">—</strong></div>
            </div>
        </div>
        <p class="simple-preview-error" data-editor-error role="alert" hidden></p>
        <div class="simple-line-editor-actions"><button type="submit" class="btn btn-primary" data-line-apply>إضافة للطلب</button><button type="button" class="btn btn-ghost" data-modal-close>إلغاء</button></div>
    </form>
    <form id="simple-catalog-create" action="{{ route('admin.simple-orders.catalog.store') }}" method="post" enctype="multipart/form-data" data-no-lock hidden>
        @csrf<input type="hidden" name="idempotency_key" value="{{ Str::uuid() }}">
        <p class="simple-stock-form-title">صنف جديد في الستوك اليدوي</p>
        <div class="form-grid"><x-ui.input name="name" label="اسم الصنف" maxlength="160" required /><x-ui.input name="unit" label="الوحدة" value="قطعة" maxlength="30" required /><div class="field span-full"><label class="field__label" for="catalog-image">صورة الصنف (اختياري)</label><input id="catalog-image" type="file" name="image" accept="image/jpeg,image/png,image/webp"></div></div>
        <p class="simple-preview-error" data-catalog-error role="alert" hidden></p>
        <div class="simple-line-editor-actions"><button type="submit" class="btn btn-primary">حفظ الصنف</button><button type="button" class="btn btn-ghost" data-catalog-cancel>رجوع</button></div>
    </form>
</x-ui.modal>
