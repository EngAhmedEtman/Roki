import { normalizeMoney, parseCents } from './finance-math.js';

document.addEventListener('click', event => { if (event.target.closest('[data-simple-order-print]')) window.print(); });
const boundEditors = new WeakSet();
function initSimpleOrderEditor() {
const root = document.querySelector('[data-simple-order-editor]');
const form = document.getElementById('simple-order-form');
if (root && form && !boundEditors.has(root)) {
    boundEditors.add(root);
    const wire = () => window.Livewire.find(root.closest('[data-independent-editor]').getAttribute('wire:id'));
    const catalog = JSON.parse(root.dataset.simpleCatalog);
    const container = document.getElementById('simple-order-items');
    const template = document.getElementById('simple-order-item-template');
    const picker = document.getElementById('simple-item-picker');
    const editor = document.getElementById('simple-line-editor');
    const create = document.getElementById('simple-catalog-create');
    const search = document.getElementById('simple-catalog-search');
    const grid = picker.querySelector('[data-catalog-grid]');
    const qty = document.getElementById('simple-line-quantity');
    const price = document.getElementById('simple-line-price');
    const photo = document.getElementById('simple-line-image');
    const error = picker.querySelector('[data-editor-error]');
    const MAX = 99999999999999n;
    const presets = { card: 'كارت', sticker: 'استيكر' };
    const money = cents => cents === null ? '—' : `${(Number(cents) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
    const rows = () => [...container.querySelectorAll('[data-simple-order-item]')];
    const field = (row, name) => row.querySelector(`[data-simple-field="${name}"]`);
    const previews = new Map();
    let nextIndex = rows().length;
    let state;
    let activeRow;
    let opener;
    let editorPreview;
    let busy = false;
    function revokeRow(row) {
        if (previews.has(row)) URL.revokeObjectURL(previews.get(row));
        previews.delete(row);
    }
    function paintRow(row) {
        const source = field(row, 'remove_image').checked ? '' : (previews.get(row) || row.dataset.savedImage || '');
        const image = row.querySelector('[data-simple-item-image]');
        if (source) image.src = source; else image.removeAttribute('src');
        image.hidden = !source;
        row.querySelector('[data-line-placeholder]').toggleAttribute('hidden', Boolean(source));
    }
    function lineTotal(quantity, unitPrice) {
        const normalized = normalizeMoney(quantity);
        const cents = parseCents(unitPrice);
        if (!/^\d{1,7}$/.test(normalized) || Number(normalized) < 1 || Number(normalized) > 1000000 || cents === null) return null;
        const total = BigInt(normalized) * BigInt(cents);
        return total > MAX ? null : total;
    }
    function sync() {
        let subtotal = 0n;
        let valid = true;
        const invoice = root.querySelector('[data-simple-invoice-items]');
        invoice.replaceChildren();
        rows().forEach((row, index) => {
            row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^items\[[^\]]+\]/, `items[${index}]`); });
            const total = lineTotal(field(row, 'quantity').value, field(row, 'unit_price').value);
            const title = field(row, 'title').value || 'صنف غير مكتمل';
            const detail = `${normalizeMoney(field(row, 'quantity').value) || '—'} × ${money(parseCents(field(row, 'unit_price').value) === null ? null : BigInt(parseCents(field(row, 'unit_price').value)))}`;
            if (total === null || !field(row, 'catalog_key').value || !field(row, 'title').value) valid = false;
            if (total !== null) subtotal += total;
            row.querySelector('[data-simple-item-title]').textContent = title;
            row.querySelector('[data-simple-item-detail]').textContent = detail;
            row.querySelector('[data-simple-line-total]').textContent = money(total);
            const item = document.createElement('div');
            const text = document.createElement('span'); text.textContent = title;
            const small = document.createElement('small'); small.textContent = detail; text.append(small);
            const amount = document.createElement('strong'); amount.textContent = money(total);
            item.append(text, amount); invoice.append(item);
        });
        if (!rows().length) {
            const empty = document.createElement('p'); empty.className = 'field__hint'; empty.textContent = 'أضف الأصناف لعرض الفاتورة.'; invoice.append(empty);
        }
        const charges = {};
        for (const key of ['shipping', 'discount', 'extra']) {
            const cents = parseCents(form.elements[key].value || '0');
            charges[key] = cents === null ? null : BigInt(cents);
            form.elements[key].setCustomValidity(cents === null ? 'اكتب مبلغًا صحيحًا بحد أقصى منزلتين عشريتين.' : '');
            if (cents === null) valid = false;
        }
        const total = valid ? subtotal + charges.shipping + charges.extra - charges.discount : null;
        const depositCents = parseCents(form.elements.deposit.value || '0');
        const deposit = depositCents === null ? null : BigInt(depositCents);
        form.elements.deposit.setCustomValidity(deposit === null ? 'اكتب عربونًا صحيحًا بحد أقصى منزلتين عشريتين.' : '');
        const excessiveDeposit = total !== null && deposit !== null && deposit > total;
        if (excessiveDeposit) form.elements.deposit.setCustomValidity('العربون أكبر من إجمالي الأوردر.');
        const invalidTotal = subtotal > MAX || (total !== null && (total < 0 || total > MAX));
        const message = root.querySelector('[data-simple-order-error]');
        message.hidden = !invalidTotal && !excessiveDeposit;
        message.textContent = total !== null && total < 0 ? 'الخصم أكبر من إجمالي الأوردر.' : 'الإجمالي يتجاوز الحد المسموح.';
        if (invalidTotal) form.elements.discount.setCustomValidity(message.textContent);
        if (excessiveDeposit && !invalidTotal) message.textContent = 'العربون أكبر من إجمالي الأوردر.';
        const values = { subtotal: valid ? subtotal : null, ...charges, total: invalidTotal ? null : total, deposit, remaining: !invalidTotal && !excessiveDeposit && total !== null && deposit !== null ? total - deposit : null };
        for (const [key, value] of Object.entries(values)) root.querySelector(`[data-simple-invoice="${key}"]`).textContent = money(['discount', 'deposit'].includes(key) && value !== null ? -value : value);
        root.querySelector('[data-simple-empty]').hidden = rows().length > 0;
        root.querySelectorAll('[data-add-line]').forEach(button => { button.disabled = rows().length >= 30; });
    }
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
    function paintEditor() {
        if (editorPreview) URL.revokeObjectURL(editorPreview);
        editorPreview = state.upload ? URL.createObjectURL(state.upload) : null;
        const ready = state.key !== 'custom' && state.kind !== 'card' && state.kind !== 'sticker';
        picker.querySelector('.simple-editor-image').hidden = ready;
        picker.querySelector('.simple-line-entry').classList.toggle('simple-line-entry--plain', ready);
        const source = state.remove ? '' : (editorPreview || state.base);
        const image = picker.querySelector('[data-editor-image]');
        if (source) image.src = source; else image.removeAttribute('src');
        image.hidden = !source;
        picker.querySelector('[data-editor-photo-empty]').hidden = Boolean(source);
        picker.querySelector('[data-editor-photo-change]').hidden = !source;
        picker.querySelector('[data-editor-remove-image]').hidden = !source;
        picker.querySelectorAll('[data-line-kind]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.lineKind === state.kind)));
        picker.querySelector('[data-line-stock]').hidden = state.kind !== 'stock';
        const selected = state.kind === 'stock' && Boolean(state.key);
        picker.querySelector('[data-stock-selected]').hidden = !selected;
        picker.querySelector('[data-stock-browser]').hidden = selected;
        picker.querySelector('[data-stock-name]').textContent = state.title;
        const legacy = picker.querySelector('[data-line-legacy]'); legacy.hidden = state.kind !== 'legacy'; legacy.textContent = state.title;
        picker.querySelector('[data-editor-total]').textContent = money(lineTotal(qty.value, price.value));
    }
    function chooseKind(kind) {
        const key = kind === 'stock' ? '' : 'custom';
        if (state.key !== key) { state.base = ''; state.remove = false; }
        if (kind === 'stock') { state.upload = null; photo.value = ''; photo.setCustomValidity(''); }
        state.kind = kind; state.key = key; state.title = presets[kind] || '';
        error.hidden = true; paintEditor();
        if (kind === 'stock') { renderCatalog(); search.focus(); } else qty.focus();
    }
    function selectStock(key) {
        if (state.key !== key) { state.base = ''; state.remove = false; }
        state.upload = null; photo.value = ''; photo.setCustomValidity('');
        state.kind = 'stock'; state.key = key; state.title = catalog[key].title;
        paintEditor(); qty.focus();
    }
    function openEditor(row, kind = 'card', trigger = null) {
        activeRow = row; opener = trigger || row?.querySelector('[data-edit-line]');
        editor.reset(); create.hidden = true; editor.hidden = false; search.value = ''; error.hidden = true;
        photo.setCustomValidity(''); qty.setCustomValidity(''); price.setCustomValidity('');
        if (row) {
            const key = field(row, 'catalog_key').value;
            const title = field(row, 'title').value;
            const inferred = key.startsWith('manual:') ? 'stock' : (key === 'custom' ? Object.keys(presets).find(type => presets[type] === title) : null);
            state = { kind: inferred || 'legacy', key, title, base: row.dataset.savedImage || '', upload: field(row, 'image').files[0] || null, remove: field(row, 'remove_image').checked };
            qty.value = field(row, 'quantity').value; price.value = field(row, 'unit_price').value;
        } else {
            state = { kind, key: kind === 'stock' ? '' : 'custom', title: presets[kind] || '', base: '', upload: null, remove: false };
            qty.value = '1'; price.value = '';
        }
        picker.querySelector('[data-modal-title]').textContent = row ? 'تعديل الصنف' : 'إضافة صنف';
        picker.querySelector('[data-line-apply]').textContent = row ? 'حفظ التعديل' : 'إضافة للطلب';
        renderCatalog(); paintEditor(); picker.showModal();
        (state.kind === 'stock' && !state.key ? search : qty).focus();
    }
    root.querySelectorAll('[data-add-line]').forEach(button => button.addEventListener('click', () => openEditor(null, button.dataset.addLine, button)));
    container.addEventListener('click', event => {
        const row = event.target.closest('[data-simple-order-item]');
        if (!row) return;
        if (event.target.closest('[data-edit-line]')) openEditor(row);
        if (event.target.closest('[data-simple-remove]')) { revokeRow(row); row.remove(); sync(); }
    });
    picker.querySelectorAll('[data-line-kind]').forEach(button => button.addEventListener('click', () => chooseKind(button.dataset.lineKind)));
    picker.querySelector('[data-stock-change]').addEventListener('click', () => { picker.querySelector('[data-stock-selected]').hidden = true; picker.querySelector('[data-stock-browser]').hidden = false; search.focus(); });
    search.addEventListener('input', renderCatalog);
    grid.addEventListener('click', event => { const button = event.target.closest('[data-catalog-key]'); if (button) selectStock(button.dataset.catalogKey); });
    for (const input of [qty, price]) input.addEventListener('input', () => { input.setCustomValidity(''); error.hidden = true; picker.querySelector('[data-editor-total]').textContent = money(lineTotal(qty.value, price.value)); });
    photo.addEventListener('change', () => {
        const file = photo.files[0];
        const invalid = file && (file.size > 8 * 1024 * 1024 || !/\.(jpe?g|png|webp)$/i.test(file.name) || (file.type && !/^image\/(jpeg|png|webp)$/.test(file.type)));
        photo.setCustomValidity(invalid ? 'اختار صورة JPG أو PNG أو WebP حتى 8 ميجا.' : '');
        error.hidden = !invalid; error.textContent = photo.validationMessage;
        if (invalid) { photo.reportValidity(); return; }
        if (file) { state.upload = file; state.remove = false; }
        paintEditor();
    });
    picker.querySelector('[data-editor-remove-image]').addEventListener('click', () => { state.upload = null; state.remove = true; photo.value = ''; photo.setCustomValidity(''); error.hidden = true; paintEditor(); });
    editor.addEventListener('submit', event => {
        event.preventDefault(); event.stopImmediatePropagation();
        if (!state.key) { error.textContent = 'اختار صنفًا جاهزًا.'; error.hidden = false; search.focus(); return; }
        const normalizedQty = normalizeMoney(qty.value);
        qty.setCustomValidity(/^\d{1,7}$/.test(normalizedQty) && Number(normalizedQty) >= 1 && Number(normalizedQty) <= 1000000 ? '' : 'اكتب كمية صحيحة من 1 إلى مليون.');
        price.setCustomValidity(lineTotal(qty.value, price.value) === null ? 'راجع السعر والكمية. استخدم حتى منزلتين عشريتين للسعر.' : '');
        if (!editor.reportValidity()) return;
        let row = activeRow;
        if (!row) {
            if (rows().length >= 30) return;
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(nextIndex++)));
            row = rows().at(-1);
        }
        if (field(row, 'catalog_key').value !== state.key) field(row, 'id').value = '';
        field(row, 'catalog_key').value = state.key; field(row, 'title').value = state.title;
        field(row, 'quantity').value = normalizedQty; field(row, 'unit_price').value = normalizeMoney(price.value);
        const transfer = new DataTransfer(); if (state.upload) transfer.items.add(state.upload);
        field(row, 'image').files = transfer.files; field(row, 'remove_image').checked = state.remove;
        row.dataset.savedImage = state.base; revokeRow(row);
        if (state.upload) previews.set(row, URL.createObjectURL(state.upload));
        paintRow(row); sync(); window.lucide?.createIcons(); picker.close();
    });
    picker.addEventListener('close', () => { if (editorPreview) URL.revokeObjectURL(editorPreview); editorPreview = null; opener?.isConnected && opener.focus(); });
    picker.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    picker.addEventListener('mousedown', event => { if (busy) event.stopPropagation(); });
    picker.querySelector('[data-catalog-add]')?.addEventListener('click', () => { editor.hidden = true; create.hidden = false; picker.querySelector('[data-catalog-error]').hidden = true; create.elements.name.focus(); });
    picker.querySelector('[data-catalog-cancel]').addEventListener('click', () => { create.hidden = true; editor.hidden = false; search.focus(); });
    create.addEventListener('submit', async event => {
        event.preventDefault(); event.stopImmediatePropagation(); if (busy) return;
        busy = true; const data = new FormData(create);
        const createError = picker.querySelector('[data-catalog-error]'); createError.hidden = true;
        const submit = create.querySelector('[type=submit]'); submit.textContent = 'جاري الحفظ…';
        picker.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const result = await wire().createCatalog(Object.fromEntries(data));
            if (!result.ok) { const failure = new Error(); failure.userMessage = result.errors ? Object.values(result.errors).flat().join(' ') : 'تعذر حفظ الصنف. حاول مرة أخرى.'; throw failure; }
            catalog[result.key] = result.item; create.reset(); create.elements.idempotency_key.value = crypto.randomUUID();
            create.hidden = true; editor.hidden = false; renderCatalog(); selectStock(result.key);
        } catch (failure) { createError.textContent = failure.userMessage || 'تعذر الحفظ. راجع الاتصال وحاول مرة أخرى.'; createError.hidden = false; }
        finally { busy = false; submit.textContent = 'حفظ الصنف'; picker.querySelectorAll('button').forEach(button => { button.disabled = false; }); }
    });
    form.addEventListener('input', sync); form.addEventListener('change', sync);
    let saving = false;
    form.addEventListener('submit', async event => {
        event.preventDefault(); event.stopImmediatePropagation();
        if (saving) return;
        const invalid = rows().find(row => !field(row, 'catalog_key').value || !field(row, 'title').value || lineTotal(field(row, 'quantity').value, field(row, 'unit_price').value) === null);
        if (!rows().length || invalid) { openEditor(invalid || null); return; }
        if (!form.reportValidity()) return;
        saving = true;
        const submit = document.getElementById('simple-order-save');
        const originalText = submit.textContent;
        submit.disabled = true;
        let feedback = root.querySelector('[data-livewire-order-feedback]');
        if (!feedback) { feedback = document.createElement('div'); feedback.className = 'iw-errors'; feedback.dataset.livewireOrderFeedback = ''; feedback.setAttribute('role','alert'); root.prepend(feedback); }
        feedback.hidden = true;
        try {
            const payload = {};
            for (const key of ['customer_name','phone','alternate_phone','address','delivery_date','aramex_code','shipping','discount','extra','deposit','notes','idempotency_key','version']) if (form.elements[key]) payload[key] = form.elements[key].value;
            payload.remove_attachments = [...form.querySelectorAll('[name="remove_attachments[]"]:checked')].map(input => input.value);
            payload.items = rows().map(row => ({ id: field(row,'id').value, catalog_key: field(row,'catalog_key').value, title: field(row,'title').value, quantity: field(row,'quantity').value, unit_price: field(row,'unit_price').value, remove_image: field(row,'remove_image').checked ? '1':'0' }));
            const uploads = [];
            rows().forEach((row,index) => { const file = field(row,'image').files[0]; if (file) uploads.push([`uploads.images.${index}`,file]); });
            [...document.getElementById('simple-pdfs').files].forEach((file,index) => uploads.push([`uploads.pdfs.${index}`,file]));
            wire().$set('uploads', [], false);
            for (const [index,[property,file]] of uploads.entries()) {
                submit.textContent = `رفع الملفات (${index+1}/${uploads.length})…`;
                await new Promise((resolve,reject) => wire().upload(property,file,resolve,() => reject(new Error('تعذّر رفع الملف. راجع الاتصال وحاول مرة أخرى.'))));
            }
            submit.textContent = 'جارٍ حفظ الأوردر…';
            const result = await wire().saveOrder(payload);
            if (result?.ok) { window.Livewire.navigate(result.url); return; }
            feedback.textContent = result?.errors ? Object.values(result.errors).flat().join(' · ') : 'تعذّر الحفظ. راجع البيانات وحاول مرة أخرى.';
            feedback.hidden = false; feedback.scrollIntoView({ block: 'center', behavior: 'smooth' });
        } catch (failure) { feedback.textContent = failure.message || 'تعذّر الحفظ. حاول مرة أخرى.'; feedback.hidden = false; }
        finally { saving = false; submit.disabled = false; submit.textContent = originalText; }
    });
    const pdfs = document.getElementById('simple-pdfs');
    pdfs.addEventListener('change', () => {
        const files = [...pdfs.files];
        const invalid = files.length > 10 || files.some(file => !/\.pdf$/i.test(file.name) || file.size > 20 * 1024 * 1024);
        pdfs.setCustomValidity(invalid ? 'اختار حتى 10 ملفات PDF، كل ملف حتى 20 ميجا.' : '');
        root.querySelector('[data-pdf-selection]').textContent = files.length ? files.map(file => file.name).join(' · ') : 'اختياري · حتى 10 ملفات، كل ملف حتى 20 ميجا.';
        if (invalid) pdfs.reportValidity();
    });
    const releasePreviews = () => { for (const row of previews.keys()) revokeRow(row); };
    window.addEventListener('pagehide', releasePreviews);
    document.addEventListener('livewire:navigating', () => { releasePreviews(); window.removeEventListener('pagehide', releasePreviews); }, { once: true });
    rows().forEach(paintRow); sync();
}

}
initSimpleOrderEditor();
document.addEventListener('livewire:navigated', initSimpleOrderEditor);
