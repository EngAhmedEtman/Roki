import { createIcons, icons } from 'lucide';
import { normalizeMoney, parseCents, settlementPreview } from './finance-math.js';
import './simple-accounts.js';
import './manual-stock.js';
import './independent-custody.js';
import './simple-orders.js';
import './simple-order-list.js';

/* ---------- Icons ---------- */
const renderIcons = () => createIcons({ icons });
window.lucide = { createIcons: renderIcons };
renderIcons();
let iconTimer;
new MutationObserver(() => {
    if (!document.querySelector('i[data-lucide]')) return;
    clearTimeout(iconTimer);
    iconTimer = setTimeout(renderIcons, 30);
}).observe(document.body, { childList: true, subtree: true });

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const formatMoney = cents => `${(cents / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
const toNumber = value => {
    const normalized = normalizeMoney(value ?? '');
    return normalized === '' || Number.isNaN(Number(normalized)) ? 0 : Number(normalized);
};

/* ---------- Sidebar ---------- */
const sidebar = $('#admin-sidebar');
const backdrop = $('#sidebar-backdrop');
const menuButton = $('#sidebar-open');
function setSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('is-open', open);
    if (backdrop) backdrop.hidden = !open;
    menuButton?.setAttribute('aria-expanded', String(open));
    document.body.style.overflow = open ? 'hidden' : '';
}
menuButton?.addEventListener('click', () => setSidebar(true));
$('#mobile-more')?.addEventListener('click', () => setSidebar(true));
backdrop?.addEventListener('click', () => setSidebar(false));
$('#sidebar-close')?.addEventListener('click', () => setSidebar(false));
document.addEventListener('keydown', e => { if (e.key === 'Escape') setSidebar(false); });

/* ---------- Toasts ---------- */
function hideToast(toast) {
    toast.style.transition = 'opacity .2s';
    toast.style.opacity = '0';
    setTimeout(() => toast.remove(), 200);
}
window.showToast = (message, type = 'success', duration = 4000) => {
    const box = $('#toasts');
    if (!box) return;
    const toast = document.createElement('div');
    toast.className = `toast toast--${type === 'error' ? 'error' : 'success'}`;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const icon = document.createElement('i');
    icon.dataset.lucide = type === 'error' ? 'circle-alert' : 'circle-check';
    const text = document.createElement('div');
    text.textContent = message;
    const close = document.createElement('button');
    close.type = 'button';
    close.dataset.toastClose = '';
    close.setAttribute('aria-label', 'إغلاق');
    close.textContent = '×';
    toast.append(icon, text, close);
    box.append(toast);
    renderIcons();
    if (duration) setTimeout(() => hideToast(toast), duration);
};
$$('[data-autohide]').forEach(toast => setTimeout(() => hideToast(toast), 5000));
document.addEventListener('click', e => {
    const close = e.target.closest('[data-toast-close]');
    if (close) hideToast(close.closest('.toast'));
});

/* ---------- Dependent fields ---------- */
function syncDepends(root = document) {
    $$('[data-depends]', root).forEach(block => {
        const scope = block.closest('form') || document;
        const control = scope.elements ? scope.elements[block.dataset.depends] : $(`[name="${block.dataset.depends}"]`, scope);
        if (!control) return;
        let value = control.value;
        if (control instanceof RadioNodeList) value = control.value;
        else if (control.type === 'checkbox') value = control.checked ? (control.value || '1') : '';
        const allowed = (block.dataset.dependsValue ?? '').split(',');
        const show = block.dataset.dependsValue === undefined ? Boolean(value) : allowed.includes(String(value));
        block.hidden = !show;
        $$('input, select, textarea', block).forEach(input => { input.disabled = !show; });
    });
}
document.addEventListener('change', e => { if (e.target.form || e.target.name) syncDepends(e.target.form || document); });
syncDepends();

// Filters: always open on desktop, collapsible on phones.
if (window.matchMedia("(min-width: 768px)").matches) {
    document.querySelectorAll("details[data-filters]").forEach((d) => { d.open = true; });
}

/* ---------- Modals ---------- */
function fillForm(form, values) {
    for (const [name, value] of Object.entries(values)) {
        const field = form.elements[name];
        if (!field) continue;
        if (field instanceof RadioNodeList) {
            [...field].forEach(input => {
                if (input.type === 'hidden') return;
                if (input.type === 'radio') input.checked = String(input.value) === String(value);
                else if (input.type === 'checkbox') input.checked = value === true || String(input.value) === String(value);
                else input.value = value ?? '';
            });
        } else if (field.type === 'checkbox') {
            field.checked = Boolean(value) && value !== '0';
        } else if (field.type !== 'file') {
            field.value = value ?? '';
        }
        field.dispatchEvent?.(new Event('change', { bubbles: true }));
    }
}
function openModal(dialog, trigger = null) {
    if (!dialog) return;
    const form = $('form', dialog);
    const title = $('[data-modal-title]', dialog);
    if (title && !title.dataset.original) title.dataset.original = title.textContent;
    if (trigger && form) {
        form.reset();
        $$('[aria-invalid]', form).forEach(input => input.removeAttribute('aria-invalid'));
        $$('.field__error, .modal__body > .callout.tone-danger', form).forEach(node => node.remove());
        const action = trigger.dataset.action || form.dataset.defaultAction;
        if (action) {
            form.action = action;
            const field = $('[data-action-field]', form);
            if (field) field.value = action;
        }
        if (trigger.dataset.fill) {
            try { fillForm(form, JSON.parse(trigger.dataset.fill)); } catch { /* ignore malformed */ }
        }
        $$('[data-account]', form).forEach(applyStoredAccount);
    }
    if (title) title.textContent = trigger?.dataset.title || title.dataset.original;
    syncDepends(dialog);
    dialog.showModal();
    const first = $('[autofocus]', dialog) || $('.modal__body input:not([type=hidden]):not([disabled]), .modal__body select:not([disabled]), .modal__body textarea', dialog);
    if (first && window.matchMedia('(min-width: 768px)').matches) first.focus();
}
window.openModal = id => openModal(document.getElementById(id));
document.addEventListener('click', e => {
    const opener = e.target.closest('[data-modal-open]');
    if (opener) {
        e.preventDefault();
        opener.closest('details')?.removeAttribute('open');
        openModal(document.getElementById(opener.dataset.modalOpen), opener);
        return;
    }
    const closer = e.target.closest('[data-modal-close]');
    if (closer) closer.closest('dialog')?.close();
});
document.addEventListener('mousedown', e => {
    if (e.target instanceof HTMLDialogElement && e.target.open) {
        const rect = e.target.getBoundingClientRect();
        const inside = e.clientX >= rect.left && e.clientX <= rect.right && e.clientY >= rect.top && e.clientY <= rect.bottom;
        if (!inside) e.target.close();
    }
});
// Reopen the dialog whose form failed validation (or "save and add another").
if (window.__reopenModal) {
    const dialog = document.getElementById(window.__reopenModal);
    const form = dialog && $('form', dialog);
    if (form && window.__reopenAction) {
        try {
            const url = new URL(window.__reopenAction, location.href);
            if (url.origin === location.origin) {
                form.action = url.href;
                const field = $('[data-action-field]', form);
                if (field) field.value = url.href;
            }
        } catch { /* ignore */ }
    }
    if (dialog) {
        const title = $('[data-modal-title]', dialog);
        if (title) title.dataset.original = title.textContent;
        syncDepends(dialog);
        dialog.showModal();
    }
} else {
    const params = new URLSearchParams(location.search);
    const auto = $$('dialog[data-open-on]').find(dialog => {
        const [key, value] = dialog.dataset.openOn.split('=');
        return params.has(key) && (value === undefined || params.get(key) === value);
    });
    if (auto) {
        openModal(auto);
        const [key] = auto.dataset.openOn.split('=');
        params.delete(key);
        history.replaceState(null, '', `${location.pathname}${params.size ? `?${params}` : ''}${location.hash}`);
    }
}

/* ---------- Forms ---------- */
document.addEventListener('submit', e => {
    const form = e.target;
    const message = form.dataset.confirm || e.submitter?.dataset.confirm;
    if (message && !confirm(message)) { e.preventDefault(); return; }
    $$('[data-money]', form).forEach(input => { input.value = normalizeMoney(input.value); });
    if (form.method.toLowerCase() === 'post' && !form.hasAttribute('data-no-lock')) {
        setTimeout(() => $$('button[type=submit], button:not([type])', form).forEach(button => { button.disabled = true; }), 0);
        setTimeout(() => $$('button[type=submit], button:not([type])', form).forEach(button => { button.disabled = false; }), 8000);
    }
});
document.addEventListener('click', e => {
    const link = e.target.closest('a[data-confirm]');
    if (link && !confirm(link.dataset.confirm)) e.preventDefault();
});
document.addEventListener('change', e => { if (e.target.matches('[data-money]')) e.target.value = normalizeMoney(e.target.value); });

// Close open row menus when clicking elsewhere.
document.addEventListener('click', e => {
    $$('details.menu[open]').forEach(menu => { if (!menu.contains(e.target)) menu.removeAttribute('open'); });
});

/* ---------- Remember last used account ---------- */
const accountKey = `roki-account-${$('meta[name="user-id"]')?.content || 'staff'}`;
function applyStoredAccount(select) {
    if (select.value || select.dataset.fixed !== undefined || select.name !== 'from_account_id') return;
    const last = localStorage.getItem(accountKey);
    if ([...select.options].some(option => option.value === last)) select.value = last;
}
$$('[data-account]').forEach(select => {
    if (!window.__reopenModal) applyStoredAccount(select);
    select.addEventListener('change', () => { if (select.name === 'from_account_id' && select.value) localStorage.setItem(accountKey, select.value); });
});

/* ---------- Global search ---------- */
let searchTimer;
let searchSequence = 0;
$('#global-search')?.addEventListener('input', e => {
    clearTimeout(searchTimer);
    const query = e.target.value.trim();
    const current = ++searchSequence;
    const target = $('#search-results');
    target.replaceChildren();
    if (query.length < 2) return;
    searchTimer = setTimeout(async () => {
        try {
            const response = await fetch(`/admin/search?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
            if (!response.ok || current !== searchSequence) return;
            const rows = await response.json();
            if (current !== searchSequence) return;
            if (!rows.length) {
                const empty = document.createElement('a');
                empty.textContent = 'لا توجد نتائج — اضغط Enter للبحث في الطلبات';
                empty.href = `/admin/orders?q=${encodeURIComponent(query)}`;
                target.replaceChildren(empty);
                return;
            }
            target.replaceChildren(...rows.map(row => {
                const link = document.createElement('a');
                link.href = row.url;
                const name = document.createElement('span');
                name.textContent = row.name;
                const code = document.createElement('strong');
                code.textContent = row.code;
                link.append(name, code);
                return link;
            }));
        } catch { /* offline */ }
    }, 250);
});
document.addEventListener('click', e => { if (!e.target.closest('.app-search')) $('#search-results')?.replaceChildren(); });

/* ---------- Date range presets ---------- */
$$('[data-range-presets]').forEach(select => select.addEventListener('change', () => {
    const option = select.selectedOptions[0];
    if (!option.dataset.from) return;
    select.form.elements.from.value = option.dataset.from;
    select.form.elements.to.value = option.dataset.to;
    select.form.requestSubmit();
}));

/* ---------- Transfer preview ---------- */
document.addEventListener('input', updateTransferPreview);
document.addEventListener('change', updateTransferPreview);
function updateTransferPreview(e) {
    const form = e.target.closest?.('form');
    const output = form && $('[data-transfer-preview]', form);
    if (!output) return;
    const from = form.elements.from_account_id?.selectedOptions[0];
    const to = form.elements.to_account_id?.selectedOptions[0];
    if (!from?.value || !to?.value) { output.hidden = true; return; }
    const amount = parseCents(form.elements.amount.value || '0') || 0;
    const fee = parseCents(form.elements.fee?.value || '0') || 0;
    output.hidden = false;
    output.textContent = `بعد التحويل: ${from.dataset.name} ${formatMoney(Number(from.dataset.balance) - amount - fee)} · ${to.dataset.name} ${formatMoney(Number(to.dataset.balance) + amount)}`;
}

/* ---------- Courier settlement preview (non-Livewire form) ---------- */
const settlement = $('#courier-settlement-form');
settlement?.addEventListener('input', () => {
    const expected = $$('[data-receivable]:checked', settlement).reduce((sum, input) => sum + Number(input.dataset.receivable), 0);
    const received = parseCents(settlement.elements.received?.value || '0') || 0;
    const preview = settlementPreview(expected, received);
    $('#courier-preview').textContent = `المتوقع: ${formatMoney(expected)} · العمولة: ${formatMoney(preview.fee)} · الزيادة: ${formatMoney(preview.surplus)}${preview.warning ? ' · تنبيه: الفرق أكبر من 10%' : ''}`;
});

/* ---------- Line items editor (purchases, stock transfer, counts, packaging) ---------- */
function linesTotals(box) {
    let grand = 0;
    let count = 0;
    $$('[data-line]', box).forEach(row => {
        const qty = toNumber($('[data-line-qty]', row)?.value);
        const cost = toNumber($('[data-line-cost]', row)?.value);
        const total = Math.round(qty * cost * 100);
        const cell = $('[data-line-total]', row);
        if (cell) cell.textContent = total ? formatMoney(total) : '—';
        grand += total;
        if ($('[data-line-product]', row)?.value) count++;
    });
    $$('[data-lines-total]', box.closest('form') || box).forEach(node => { node.textContent = formatMoney(grand); });
    $$('[data-lines-count]', box.closest('form') || box).forEach(node => { node.textContent = String(count); });
}
function productPicked(select) {
    const row = select.closest('[data-line]');
    const option = select.selectedOptions[0];
    if (!row || !option) return;
    const cost = $('[data-line-cost]', row);
    if (cost && option.dataset.cost !== undefined && (!cost.value || cost.dataset.auto === '1')) {
        cost.value = option.dataset.cost;
        cost.dataset.auto = '1';
    }
    const unit = $('[data-line-unit]', row);
    if (unit) unit.textContent = option.dataset.unit || '';
    const stock = $('[data-line-stock]', row);
    if (stock) stock.textContent = option.value && option.dataset.stock !== undefined ? `المتاح: ${option.dataset.stock}` : '';
}
document.addEventListener('click', e => {
    const add = e.target.closest('[data-line-add]');
    if (add) {
        const box = add.closest('[data-lines]');
        const template = $('template[data-line-template]', box);
        const index = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
        $('[data-lines-body]', box).insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__i__', index));
        renderIcons();
        const rows = $$('[data-line]', box);
        $('select, input', rows[rows.length - 1])?.focus();
        linesTotals(box);
        return;
    }
    const remove = e.target.closest('[data-line-remove]');
    if (remove) {
        const box = remove.closest('[data-lines]');
        const row = remove.closest('[data-line]');
        if ($$('[data-line]', box).length > 1) row.remove();
        else $$('input, select', row).forEach(input => { input.value = ''; });
        linesTotals(box);
    }
});
document.addEventListener('input', e => {
    if (e.target.matches('[data-line-cost]')) e.target.dataset.auto = '0';
    const box = e.target.closest('[data-lines]');
    if (box) linesTotals(box);
});
document.addEventListener('change', e => {
    if (e.target.matches('[data-line-product]')) productPicked(e.target);
    const box = e.target.closest('[data-lines]');
    if (box) linesTotals(box);
});
$$('[data-lines]').forEach(box => { $$('[data-line-product]', box).forEach(productPicked); linesTotals(box); });

/* ---------- Legacy helpers still used by order screens ---------- */
let supplyIndex = Date.now();
$('#add-order-supply')?.addEventListener('click', () => {
    const template = $('#order-supply-template');
    $('#order-supplies').insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__SUPPLY__', String(supplyIndex++)));
    renderIcons();
});
document.addEventListener('click', e => {
    const remove = e.target.closest('[data-supply-remove]');
    if (remove) remove.closest('[data-supply-row]')?.remove();
});
document.addEventListener('change', e => {
    if (!e.target.matches('[data-field="product_id"]')) return;
    const row = e.target.closest('[data-item-row]');
    const option = e.target.selectedOptions[0];
    if (row && option?.value) {
        const title = $('[data-field="title"]', row);
        const price = $('[data-field="unit_price"]', row);
        if (title && (!title.value || title.dataset.auto === '1')) { title.value = option.dataset.title; title.dataset.auto = '1'; }
        if (price && option.dataset.price && (!price.value || price.dataset.auto === '1')) { price.value = option.dataset.price; price.dataset.auto = '1'; }
        row.dispatchEvent(new Event('input', { bubbles: true }));
    }
});
document.addEventListener('click', e => {
    const add = e.target.closest('[data-repeat-add]');
    if (add) {
        const list = add.closest('[data-repeat-list]');
        const row = $('[data-repeat-row]', list).cloneNode(true);
        const index = Date.now();
        $$('[name]', row).forEach(input => { input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`); input.value = ''; });
        list.insertBefore(row, add);
    }
    const remove = e.target.closest('[data-repeat-remove]');
    if (remove) {
        const list = remove.closest('[data-repeat-list]');
        if ($$('[data-repeat-row]', list).length > 1) remove.closest('[data-repeat-row]').remove();
    }
});

/* ---------- Customer lookup on the order form ---------- */
$('#customer-order-form [name="phone"]')?.addEventListener('blur', async e => {
    if (e.target.value.trim().length < 6) return;
    try {
        const response = await fetch(`/admin/customers/lookup?phone=${encodeURIComponent(e.target.value)}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const customer = await response.json();
        if (!customer) return;
        let filled = false;
        for (const [field, value] of Object.entries({ customer_name: customer.name, address: customer.address, alternate_phone: customer.alternate_phone })) {
            const input = $(`#customer-order-form [name="${field}"]`);
            if (input && !input.value && value) { input.value = value; filled = true; }
        }
        if (filled) window.showToast('عميل سابق — اتملت بياناته تلقائياً.');
    } catch { /* offline */ }
});

/* ---------- Copy buttons ---------- */
document.addEventListener('click', async e => {
    const button = e.target.closest('[data-copy]');
    if (!button) return;
    try { await navigator.clipboard.writeText(button.dataset.copy); window.showToast('تم النسخ.'); } catch { /* ignore */ }
});

if ('serviceWorker' in navigator && window.isSecureContext) navigator.serviceWorker.register('/sw.js').catch(() => {});
