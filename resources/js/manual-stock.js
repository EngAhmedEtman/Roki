import { normalizeMoney } from './finance-math.js';

const root = document.querySelector('[data-manual-stock]');
const form = document.querySelector('#manual-movement-modal form');
if (root) {
    document.addEventListener('submit', event => {
        event.target.querySelectorAll('[data-quantity]').forEach(input => { input.value = normalizeMoney(input.value); });
    });
}
if (root && form) {
    const items = JSON.parse(root.dataset.stockValues);
    const quantity = form.elements.quantity;
    const format = (value, unit) => `${(value / 1000).toLocaleString('en-US', { maximumFractionDigits: 3 })} ${unit}`;
    function sync() {
        const item = items[form.elements.item_id.value];
        const type = form.elements.type.value;
        const value = normalizeMoney(quantity.value);
        const valid = /^\d{1,9}(?:\.\d{1,3})?$/.test(value);
        const [whole, fraction = ''] = valid ? value.split('.') : ['0'];
        const milli = valid ? Number(whole) * 1000 + Number(fraction.padEnd(3, '0')) : null;
        const after = item && milli !== null ? (type === 'count' ? milli : item.quantity + (type === 'out' ? -milli : milli)) : null;
        form.querySelector('[data-stock-before]').textContent = item ? format(item.quantity, item.unit) : '—';
        form.querySelector('[data-stock-after]').textContent = after === null ? '—' : format(after, item.unit);
        form.querySelector('label[for="manual-move-quantity"]').firstChild.textContent = type === 'count' ? 'إجمالي الكمية الفعلية ' : 'كمية الحركة ';
        form.querySelector('#manual-move-help').textContent = type === 'count' ? 'اكتب إجمالي الموجود فعليًا؛ هنسجل فرق التسوية تلقائيًا.' : 'اكتب كمية الإضافة أو السحب فقط، وليس إجمالي الموجود.';
        if (!form.dataset.keepExpected || form.elements.item_id.value !== form.dataset.keepExpected) {
            form.elements.expected_quantity.value = item?.quantity ?? '';
        }
        const invalid = after !== null && (after < 0 || (milli === 0 && type !== 'count'));
        const message = after < 0 ? 'كمية السحب أكبر من الموجود.' : 'الكمية لازم تكون أكبر من صفر.';
        quantity.setCustomValidity(invalid ? message : '');
        const error = form.querySelector('[data-stock-error]');
        error.hidden = !invalid;
        error.textContent = invalid ? message : '';
    }
    if (form.querySelector('.callout.tone-danger')) form.dataset.keepExpected = form.elements.item_id.value;
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    form.addEventListener('reset', () => { delete form.dataset.keepExpected; queueMicrotask(sync); });
    sync();
}
