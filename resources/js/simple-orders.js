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
    form.addEventListener('change', sync);
    document.getElementById('simple-add-item').addEventListener('click', () => {
        if (rows().length >= 30) return;
        container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
        sync();
        openPicker(rows().at(-1));
    });
    container.addEventListener('click', event => {
        const remove = event.target.closest('[data-simple-remove]');
        if (remove && rows().length > 1) { remove.closest('[data-simple-order-item]').remove(); sync(); }
    });
    form.addEventListener('submit', event => {
        const blank = rows().find(row => !field(row, 'catalog_key').value);
        if (blank) { event.preventDefault(); event.stopImmediatePropagation(); openPicker(blank); return; }
        rows().forEach(row => { field(row, 'quantity').value = normalizeMoney(field(row, 'quantity').value); });
    });
    const picker = document.getElementById('simple-item-picker');
    const search = document.getElementById('simple-catalog-search');
    const grid = picker.querySelector('[data-catalog-grid]');
    const create = document.getElementById('simple-catalog-create');
    const createError = picker.querySelector('[data-catalog-error]');
    let activeRow;
    let opener;
    let focusAfterClose;
    let busy = false;
    function renderCatalog() {
        grid.replaceChildren();
        const query = search.value.trim().toLocaleLowerCase('ar');
        for (const [key, option] of Object.entries(catalog)) {
            if (!option.title.toLocaleLowerCase('ar').includes(query)) continue;
            const button = document.createElement('button'); button.type = 'button'; button.className = 'simple-catalog-option'; button.dataset.catalogKey = key;
            if (option.image_url) { const img = document.createElement('img'); img.src = option.image_url; img.alt = ''; img.loading = 'lazy'; button.append(img); }
            else { const placeholder = document.createElement('span'); placeholder.className = 'simple-image-placeholder'; placeholder.textContent = 'بدون صورة'; button.append(placeholder); }
            const name = document.createElement('strong'); name.textContent = option.title;
            const unit = document.createElement('small'); unit.textContent = option.unit;
            button.append(name, unit); grid.append(button);
        }
        picker.querySelector('[data-catalog-empty]').hidden = grid.childElementCount > 0;
    }
    function showCreate(show) {
        create.hidden = !show; grid.hidden = show; search.closest('.field').hidden = show;
        picker.querySelector('[data-catalog-add]').hidden = show;
        picker.querySelector('[data-catalog-empty]').hidden = show || grid.childElementCount > 0;
        (show ? create.elements.name : search).focus();
    }
    function openPicker(row) {
        activeRow = row; opener = row.querySelector('[data-pick-simple-item]'); focusAfterClose = opener; search.value = '';
        renderCatalog(); showCreate(false); picker.showModal(); search.focus();
    }
    function select(key, row = activeRow) {
        if (!row?.isConnected) return;
        const option = catalog[key];
        if (field(row, 'catalog_key').value !== key) { field(row, 'id').value = ''; }
        field(row, 'catalog_key').value = key; field(row, 'title').value = option.title;
        row.querySelector('[data-simple-item-title]').textContent = option.title;
        const image = row.querySelector('[data-simple-item-image]');
        if (option.image_url) image.src = option.image_url; else image.removeAttribute('src');
        image.hidden = !option.image_url;
        sync(); focusAfterClose = field(row, 'quantity'); picker.close();
    }
    container.addEventListener('click', event => { const button = event.target.closest('[data-pick-simple-item]'); if (button) openPicker(button.closest('[data-simple-order-item]')); });
    search.addEventListener('input', renderCatalog);
    grid.addEventListener('click', event => { const option = event.target.closest('[data-catalog-key]'); if (option) select(option.dataset.catalogKey); });
    picker.querySelector('[data-catalog-add]').addEventListener('click', () => showCreate(true));
    picker.querySelector('[data-catalog-cancel]').addEventListener('click', () => showCreate(false));
    picker.addEventListener('close', () => focusAfterClose?.isConnected && focusAfterClose.focus());
    picker.addEventListener('mousedown', event => { if (busy) event.stopPropagation(); });
    picker.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    create.addEventListener('submit', async event => {
        event.preventDefault(); event.stopImmediatePropagation();
        if (busy) return;
        const row = activeRow; busy = true;
        createError.hidden = true;
        const data = new FormData(create);
        const submit = create.querySelector('[type=submit]');
        const label = submit.textContent; submit.textContent = 'جاري الحفظ…';
        picker.querySelectorAll('button').forEach(button => { button.disabled = true; });
        create.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(create.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok) {
                const error = new Error();
                error.userMessage = result.errors ? Object.values(result.errors).flat().join(' ') : (response.status === 419 ? 'انتهت الجلسة. افتح تسجيل الدخول في تبويب آخر ثم حاول مرة أخرى.' : 'تعذر حفظ الصنف. راجع الاتصال وحاول مرة أخرى.');
                throw error;
            }
            catalog[result.key] = result.item; create.reset(); create.elements.idempotency_key.value = crypto.randomUUID(); renderCatalog(); select(result.key, row);
        } catch (error) {
            createError.textContent = error.userMessage || 'تعذر حفظ الصنف. راجع الاتصال وحاول مرة أخرى.'; createError.hidden = false;
        } finally {
            busy = false; submit.textContent = label; create.removeAttribute('aria-busy'); picker.querySelectorAll('button').forEach(button => { button.disabled = false; });
        }
    });
    const pdfs = document.getElementById('simple-pdfs');
    pdfs.addEventListener('change', () => {
        const files = [...pdfs.files];
        const invalid = files.length > 10 || files.some(file => !/\.pdf$/i.test(file.name) || file.size > 20 * 1024 * 1024);
        pdfs.setCustomValidity(invalid ? 'اختار حتى 10 ملفات PDF، كل ملف بحد أقصى 20 ميجا.' : '');
        root.querySelector('[data-pdf-selection]').textContent = files.length ? files.map(file => file.name).join(' · ') : 'تقدر تضيف ملفات أخرى عند تعديل الطلب.';
        if (invalid) pdfs.reportValidity();
    });
    sync();
}
