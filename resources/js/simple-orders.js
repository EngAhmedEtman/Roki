import { normalizeMoney, parseCents } from './finance-math.js';

document.querySelector('[data-simple-order-print]')?.addEventListener('click', () => window.print());
const root = document.querySelector('[data-simple-order-editor]');
const form = document.getElementById('simple-order-form');
if (root && form) {
    const catalog = JSON.parse(root.dataset.simpleCatalog);
    const container = document.getElementById('simple-order-items');
    const template = document.getElementById('simple-order-item-template');
    const MAX = 99999999999999n;
    const money = cents => cents === null ? '—' : `${(Number(cents) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
    const rows = () => [...container.querySelectorAll('[data-simple-order-item]')];
    const field = (row, name) => row.querySelector(`[data-simple-field="${name}"]`);
    let nextIndex = rows().length;
    function sync() {
        let subtotal = 0n;
        let valid = true;
        const list = root.querySelector('[data-simple-invoice-items]');
        list.replaceChildren();
        rows().forEach((row, index) => {
            row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^items\[[^\]]+\]/, `items[${index}]`); });
            const selected = catalog[field(row, 'catalog_key').value];
            row.querySelector('[data-simple-custom-name]').hidden = Boolean(selected && field(row, 'title').value === selected.title);
            const quantity = normalizeMoney(field(row, 'quantity').value);
            const price = parseCents(field(row, 'unit_price').value);
            const quantityValid = /^\d{1,7}$/.test(quantity) && Number(quantity) > 0 && Number(quantity) <= 1000000;
            field(row, 'quantity').setCustomValidity(quantityValid ? '' : 'اكتب كمية صحيحة من 1 إلى مليون.');
            let total = quantityValid && price !== null ? BigInt(quantity) * BigInt(price) : null;
            const lineOverflow = total !== null && total > MAX;
            field(row, 'unit_price').setCustomValidity(lineOverflow ? 'إجمالي البند أكبر من الحد المسموح.' : (field(row, 'unit_price').value !== '' && price === null ? 'اكتب سعرًا صحيحًا بحد أقصى منزلتين عشريتين.' : ''));
            if (lineOverflow) total = null;
            if (total === null) valid = false; else subtotal += total;
            row.querySelector('[data-simple-line-total]').textContent = money(total);
            row.querySelector('[data-simple-remove]').disabled = rows().length === 1;
            const item = document.createElement('div');
            const text = document.createElement('span');
            text.textContent = field(row, 'title').value || `صنف ${index + 1}`;
            const detail = document.createElement('small');
            detail.textContent = `${quantity || '—'} × ${money(price === null ? null : BigInt(price))}`;
            text.append(detail);
            const value = document.createElement('strong'); value.textContent = money(total);
            item.append(text, value); list.append(item);
        });
        const charges = {};
        for (const key of ['shipping', 'discount', 'extra']) {
            const cents = parseCents(form.elements[key].value || '0');
            charges[key] = cents === null ? null : BigInt(cents);
            form.elements[key].setCustomValidity(cents === null ? 'اكتب مبلغًا صحيحًا بحد أقصى منزلتين عشريتين.' : '');
            if (cents === null) valid = false;
        }
        const total = valid ? subtotal + charges.shipping + charges.extra - charges.discount : null;
        const overLimit = subtotal > MAX || (total !== null && total > MAX);
        const negative = total !== null && total < 0;
        const error = root.querySelector('[data-simple-order-error]');
        error.hidden = !negative && !overLimit;
        error.textContent = negative ? 'الخصم أكبر من إجمالي الأوردر.' : 'الإجمالي يتجاوز الحد المسموح.';
        if (negative || overLimit) form.elements.discount.setCustomValidity(error.textContent);
        const values = { subtotal: valid ? subtotal : null, ...charges, total: valid && !negative && !overLimit ? total : null };
        for (const [key, value] of Object.entries(values)) {
            root.querySelector(`[data-simple-invoice="${key}"]`).textContent = money(key === 'discount' && value !== null ? -value : value);
        }
        document.getElementById('simple-add-item').disabled = rows().length >= 30;
    }
    form.addEventListener('input', sync);
    form.addEventListener('change', event => {
        if (event.target.matches('[data-simple-field="catalog_key"]')) {
            const row = event.target.closest('[data-simple-order-item]');
            const option = catalog[event.target.value];
            if (option) { field(row, 'title').value = option.title; field(row, 'unit_price').value = option.price; }
        }
        sync();
    });
    document.getElementById('simple-add-item').addEventListener('click', () => {
        if (rows().length >= 30) return;
        container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        sync();
        field(rows().at(-1), 'catalog_key').focus();
    });
    container.addEventListener('click', event => {
        const remove = event.target.closest('[data-simple-remove]');
        if (remove && rows().length > 1) { remove.closest('[data-simple-order-item]').remove(); sync(); }
    });
    form.addEventListener('submit', () => { rows().forEach(row => { field(row, 'quantity').value = normalizeMoney(field(row, 'quantity').value); }); });
    sync();
}
