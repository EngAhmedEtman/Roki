{{-- Add / edit product dialog. Edit buttons pass data-action, data-fill and data-title. --}}
@php $old = old('_modal') === 'product-form'; @endphp
<x-ui.modal id="product-form" open-on="new" title="صنف جديد" description="شوكولاتة، علب، أكياس، شرائط، فيونكات… أو أي منتج بتشتريه للطلبات." icon="package-plus" size="lg" :action="route('admin.products.store')" submit="حفظ الصنف">
    <div class="form-grid form-grid--3">
        <x-ui.input name="name" label="اسم الصنف" required maxlength="200" span />
        <div class="span-full">
            <span class="field__label mb-2">طريقة التعامل</span>
            <div class="choice-cards">
                <label class="choice-card"><input type="radio" name="track_stock" value="1" @checked(! $old || old('track_stock', '1') === '1')><span><strong>مخزني</strong><small>بتشتري كمية وتصرف منها على الطلبات، وبيتابَع رصيده.</small></span></label>
                <label class="choice-card"><input type="radio" name="track_stock" value="0" @checked($old && old('track_stock') === '0')><span><strong>يُشترى عند الطلب</strong><small>بتشتريه للطلب وتبعته على طول. الرصيد السالب = لسه مطلوب شراؤه.</small></span></label>
            </div>
            @error('track_stock')<span class="field__error">{{ $message }}</span>@enderror
        </div>
        <x-ui.money-input name="cost" label="سعر التكلفة" :required="false" hint="بيتحدث تلقائياً بآخر سعر شراء. لو غيرته، بيتعاد تقييم المخزون والطلبات الجاية بالسعر الجديد." />
        <x-ui.money-input name="sale_price" label="سعر البيع الافتراضي" :required="false" hint="السعر اللي بيظهر في الطلب لما تختار الصنف." />
        <x-ui.input name="unit" label="الوحدة" value="قطعة" required maxlength="40" list="product-units" />
        <x-ui.select name="product_category_id" label="التصنيف" :options="$categories" placeholder="بدون" />
        <x-ui.input name="sku" label="الكود (SKU)" maxlength="100" dir="ltr" />
        <div data-depends="track_stock" data-depends-value="1">
            <x-ui.input type="number" name="min_qty" label="نبّهني لما يقل عن" value="0" min="0" />
        </div>
        <x-ui.select name="is_active" label="الحالة" :options="['1' => 'نشط', '0' => 'موقوف']" value="1" />
        <x-ui.textarea name="notes" label="ملاحظات" maxlength="3000" />
    </div>
    <datalist id="product-units"><option value="قطعة"><option value="علبة"><option value="كيس"><option value="متر"><option value="لفة"><option value="كيلو"><option value="جرام"></datalist>
</x-ui.modal>
