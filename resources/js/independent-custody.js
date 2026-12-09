import { parseCents, custodyPreview } from './finance-math.js';

const root = document.querySelector('[data-independent-custody]');
const dialog = document.getElementById('custody-entry-modal');
const form = dialog?.querySelector('form');
if (root && form) {
    const balances = JSON.parse(root.dataset.custodyBalances);
    const amount = form.elements.amount;
    const cash = Number(root.dataset.cash);
    const format = cents => `${(cents / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
    let opener;
    function sync() {
        const before = balances[form.elements.holder_id.value];
        const cents = parseCents(amount.value);
        const movement = custodyPreview(cash, before ?? 0, cents ?? 0, form.elements.type.value);
        const after = before === undefined || cents === null ? null : movement.custody;
        form.querySelector('[data-custody-before]').textContent = before === undefined ? '—' : format(before);
        form.querySelector('[data-custody-after]').textContent = after === null || !Number.isSafeInteger(after) ? '—' : format(after);
        form.querySelector('[data-custody-cash]').textContent = cents === null ? '—' : format(movement.cash);
        const tooMuchCash = form.elements.type.value === 'grant' && movement.cash < 0;
        const invalid = cents === 0 || (after !== null && after < 0) || tooMuchCash;
        const message = cents === 0 ? 'المبلغ لازم يكون أكبر من صفر.' : tooMuchCash ? 'المبلغ أكبر من المتاح بالخزنة الرئيسية.' : 'المبلغ أكبر من المتبقي مع الشخص.';
        amount.setCustomValidity(invalid ? message : '');
        const error = form.querySelector('[data-custody-error]');
        error.hidden = !invalid;
        error.textContent = invalid ? message : '';
    }
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    form.addEventListener('reset', () => queueMicrotask(sync));
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-modal-open="custody-entry-modal"]');
        if (!trigger) return;
        const parent = trigger.closest('dialog');
        opener = parent && parent !== dialog ? document.querySelector('.page-header [data-modal-open="custody-entry-modal"]') : trigger;
        if (parent && parent !== dialog) parent.close();
        setTimeout(sync, 0);
    });
    dialog.addEventListener('close', () => opener?.focus());
    sync();
}
