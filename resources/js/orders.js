import '../css/orders.css';
import { calculateQuote } from './pricing';

import { toCents, orderTotals } from './order-totals';

if (typeof document !== 'undefined') {
    const format = new Intl.NumberFormat('ar-EG', {minimumFractionDigits:2,maximumFractionDigits:2});
    const money = value => `${format.format(value / 100)} ج.م.`;
    const form = document.querySelector('#customer-order-form');
    if (form) {
        const list = form.querySelector('#order-item-list');
        const config = JSON.parse(form.dataset.pricing);
        let dirty = false;
        const rows = () => [...list.querySelectorAll('[data-item-row]')];
        function update() {
            const items = rows().map((row,index) => {
                row.querySelectorAll('[data-field]').forEach(field => {field.name = `items[${index}][${field.dataset.field}]`;});
                row.querySelector('[data-remove-item]').disabled = rows().length === 1;
                const quantity = row.querySelector('[data-field=quantity]').value;
                const unit = row.querySelector('[data-field=unit_price]').value;
                row.querySelector('[data-line-total]').textContent = toCents(unit) !== null && Number.isInteger(Number(quantity)) ? money(Number(quantity)*toCents(unit)) : '—';
                return {quantity,unit_price:unit};
            });
            const totals = orderTotals(items, form.elements.discount.value, form.elements.shipping.value, form.elements.paid.value);
            for (const key of ['subtotal','discount','shipping','paid','total','balance']) form.querySelector(`#order-${key}`).textContent = totals ? money(totals[key]) : '—';
            const error = form.querySelector('#order-money-error');
            error.textContent = totals && !totals.valid ? 'الخصم لازم يكون أقل من قيمة الكروت، والمدفوع لا يزيد عن الإجمالي.' : '';
            form.querySelector('#save-customer-order').disabled = Boolean(totals && !totals.valid);
        }
        form.addEventListener('input', () => {dirty=true;update();});
        form.addEventListener('change', event => {
            dirty = true;
            if (event.target.dataset.field === 'design_id') {
                const option = event.target.selectedOptions[0];
                if (option.dataset.title) event.target.closest('[data-item-row]').querySelector('[data-field=title]').value = option.dataset.title;
            }
            update();
        });
        form.querySelector('#add-order-item').addEventListener('click', () => {
            if (rows().length >= 30) { window.showToast?.('الحد الأقصى 30 نوع كارت في الطلب.', 'warning'); return; }
            list.append(document.querySelector('#order-item-template').content.cloneNode(true)); dirty=true;update();rows().at(-1).querySelector('[data-field=title]').focus();
        });
        list.addEventListener('click', event => {
            const row = event.target.closest('[data-item-row]');
            if (!row) return;
            if (event.target.closest('[data-remove-item]') && rows().length > 1) {row.remove();dirty=true;update();}
            if (event.target.closest('[data-apply-price]')) {
                const selected = key => row.querySelector(`[data-price-addon=${key}]`).checked;
                const quote = calculateQuote({quantity:row.querySelector('[data-field=quantity]').value,ribbon:selected('ribbon'),chocolate:selected('chocolate'),sticker:selected('sticker')},config);
                const message = row.querySelector('[data-price-message]');
                if (!quote || quote.unitCents === null) {message.textContent='بعض الأسعار غير محددة أو الكمية أقل من أول شريحة. اكتب السعر المتفق عليه يدويًا.';return;}
                row.querySelector('[data-field=unit_price]').value=(quote.unitCents/100).toFixed(2);message.textContent='تمت تعبئة السعر. راجعه حسب اتفاقك مع العميل.';dirty=true;update();
            }
        });
        form.addEventListener('submit', event => {
            const files=[...form.querySelectorAll('input[type=file]')].flatMap(input=>[...input.files]);
            if (files.length>10 || files.some(file=>file.size>25*1024*1024)) {event.preventDefault();window.showToast?.('ارفع حتى 10 ملفات في الحفظة، كل ملف حتى 25 MB.', 'error');return;}
            dirty=false;const button=form.querySelector('#save-customer-order');button.disabled=true;button.textContent='جاري حفظ الطلب والملفات…';
        });
        window.addEventListener('beforeunload', event=>{if(dirty){event.preventDefault();event.returnValue='';}});
        update();
    }
    document.querySelectorAll('[data-copy-url]').forEach(button=>button.addEventListener('click',async()=>{
        const status=document.querySelector('#order-copy-status');
        try {await navigator.clipboard.writeText(button.dataset.copyUrl);status.textContent='تم نسخ الرابط العام.';}
        catch {const input=button.closest('.order-file-info').querySelector('.order-public-link');input.focus();input.select();status.textContent='الرابط متحدد؛ انسخه من الخانة.';}
    }));
}
