import '../css/orders.css';
import { toCents, orderTotals } from './order-totals';
import { formatAmount, compactDecimal } from './money';

const money = value => `${formatAmount(value)} ج.م.`;
const form = document.querySelector('#customer-order-form');
if (form) {
    const list = form.querySelector('#order-item-list');
    const pdfInput = form.querySelector('#order-pdfs');
    const pdfList = form.querySelector('#order-new-pdfs');
    const summary = form.querySelector('#order-live-summary');
    const rows = () => [...list.querySelectorAll('[data-item-row]')];
    const previews = new WeakMap();
    let dirty = false;
    let pendingPdfs = [];

    function update() {
        const currentRows = rows();
        summary.replaceChildren();
        const items = currentRows.map((row, index) => {
            row.querySelectorAll('[data-field]').forEach(field => { field.name = `items[${index}][${field.dataset.field}]`; });
            const kind = row.querySelector('[data-field=kind]').value;
            const product = kind === 'product';
            const kindLabel = { product: 'منتج', sticker: 'استيكر', design: 'كارت' }[kind] || 'كارت';
            const itemLabel = `${kindLabel} ${index + 1}`;
            row.querySelector('[data-item-number]').textContent = itemLabel;
            row.querySelector('[data-remove-item]').disabled = currentRows.length === 1;
            const quantity = row.querySelector('[data-field=quantity]').value;
            const unit = row.querySelector('[data-field=unit_price]').value;
            const amount = toCents(unit) !== null && Number.isInteger(Number(quantity)) ? Number(quantity) * toCents(unit) : null;
            row.querySelector('[data-line-total]').textContent = amount !== null ? money(amount) : '—';
            const line = document.createElement('div');
            const label = document.createElement('span');
            label.textContent = `${row.querySelector('[data-field=title]').value || itemLabel} · ${quantity || '—'} ${product ? 'قطعة' : kindLabel}`;
            const total = document.createElement('strong');
            total.textContent = amount !== null ? money(amount) : '—';
            line.append(label, total);
            summary.append(line);
            return { quantity, unit_price: unit };
        });
        const totals = orderTotals(items, form.elements.discount.value, form.elements.shipping.value, form.elements.paid.value);
        for (const key of ['subtotal', 'discount', 'shipping', 'paid', 'total', 'balance']) form.querySelector(`#order-${key}`).textContent = totals ? money(totals[key]) : '—';
        form.querySelector('#order-save-total').textContent = totals ? `المتبقي: ${money(totals.balance)}` : 'أضف الكمية وسعر القطعة';
        form.querySelector('#order-money-error').textContent = totals && !totals.valid ? 'الخصم لا يزيد عن قيمة البنود، والمدفوع لا يزيد عن الإجمالي.' : '';
        form.querySelector('#save-customer-order').disabled = Boolean(totals && !totals.valid);
    }
    function showImage(row, source) {
        const preview = row.querySelector('[data-image-preview]');
        preview.hidden = !source;
        if (source) preview.src = source;
        else preview.removeAttribute('src');
        row.querySelector('[data-image-placeholder]').hidden = Boolean(source);
        row.querySelector('.order-image-caption').textContent = source ? 'تغيير الصورة' : (row.querySelector('[data-field=kind]').value === 'product' ? 'اختيارية' : 'رفع صورة');
    }
    function syncPdfs() {
        const transfer = new DataTransfer();
        pendingPdfs.forEach(file => transfer.items.add(file));
        pdfInput.files = transfer.files;
        pdfList.replaceChildren();
        pendingPdfs.forEach((file, index) => {
            const line = document.createElement('li');
            const type = document.createElement('span');
            type.className = 'order-file-type'; type.textContent = 'PDF';
            const name = document.createElement('span');
            name.className = 'order-pdf-name'; name.textContent = file.name;
            const size = document.createElement('small');
            size.textContent = `${file.size < 1024 * 1024 ? `${Number((file.size / 1024).toFixed(1))} KB` : `${Number((file.size / 1024 / 1024).toFixed(2))} MB`} · جديد`;
            name.append(size);
            const remove = document.createElement('button');
            remove.type = 'button'; remove.className = 'order-remove-item'; remove.textContent = '×';
            remove.setAttribute('aria-label', `إزالة ${file.name} من الرفع`);
            remove.addEventListener('click', () => { pendingPdfs.splice(index, 1); dirty = true; syncPdfs(); });
            line.append(type, name, remove); pdfList.append(line);
        });
    }
    form.addEventListener('input', () => { dirty = true; update(); });
    const moneyFields = '[data-field=unit_price], [data-field=unit_cost], [name=discount], [name=shipping], [name=paid]';
    form.querySelectorAll(moneyFields).forEach(input => { input.value = compactDecimal(input.value); });
    form.addEventListener('focusout', event => {
        if (event.target.matches(moneyFields)) event.target.value = compactDecimal(event.target.value);
    });
    form.addEventListener('change', event => {
        dirty = true;
        const row = event.target.closest('[data-item-row]');
        if (event.target.dataset.field === 'image') {
            const file = event.target.files[0];
            if (previews.has(row)) URL.revokeObjectURL(previews.get(row));
            const source = file ? URL.createObjectURL(file) : '';
            previews.set(row, source); showImage(row, source);
            row.querySelector('[data-image-name]').textContent = file?.name || '';
        }
        if (event.target.dataset.field === 'design_id') {
            const option = event.target.selectedOptions[0];
            if (option.dataset.title) row.querySelector('[data-field=title]').value = option.dataset.title;
            if (!row.querySelector('[data-field=image]').files.length) showImage(row, option.dataset.image || '');
            row.querySelector('[data-image-name]').textContent = option.dataset.title || '';
        }
        if (event.target === pdfInput) {
            for (const file of pdfInput.files) {
                if (!pendingPdfs.some(existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) pendingPdfs.push(file);
            }
            syncPdfs();
        }
        update();
    });
    form.querySelectorAll('[data-add-order-kind]').forEach(button => button.addEventListener('click', () => {
        if (rows().length >= 30) { window.showToast?.('الحد الأقصى 30 بند في الطلب.', 'warning'); return; }
        const product = button.dataset.addOrderKind === 'product';
        list.append(document.querySelector(product ? '#order-product-template' : '#order-item-template').content.cloneNode(true));
        dirty = true; update(); rows().at(-1).querySelector(product ? '[data-field=title]' : '[data-field=image]').focus();
    }));
    list.addEventListener('click', event => {
        const row = event.target.closest('[data-item-row]');
        if (row && event.target.closest('[data-remove-item]') && rows().length > 1) {
            if (previews.has(row)) URL.revokeObjectURL(previews.get(row));
            row.remove(); dirty = true; update();
        }
    });
    form.addEventListener('submit', event => {
        const files = [...form.querySelectorAll('input[type=file]')].flatMap(input => [...input.files]);
        if (files.length > 10 || files.some(file => file.size > 25 * 1024 * 1024)) {
            event.preventDefault(); window.showToast?.('ارفع حتى 10 ملفات جديدة في المرة، كل ملف حتى 25 MB.', 'error'); return;
        }
        dirty = false;
        const button = form.querySelector('#save-customer-order');
        button.disabled = true; button.textContent = 'جاري الحفظ…';
    });
    window.addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    update();
}
document.querySelectorAll('[data-copy-url]').forEach(button => button.addEventListener('click', async () => {
    const status = document.querySelector('#order-copy-status');
    try { await navigator.clipboard.writeText(button.dataset.copyUrl); status.textContent = 'تم نسخ الرابط العام.'; }
    catch {
        const input = button.closest('[data-file-info]').querySelector('.order-public-link');
        input.hidden = false; input.focus(); input.select(); status.textContent = 'الرابط متحدد؛ انسخه من الخانة.';
    }
}));
