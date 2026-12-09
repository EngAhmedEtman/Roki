import { parseCents, custodyPreview } from './finance-math.js';

const root = document.querySelector('[data-simple-accounts]');
const dialog = document.getElementById('simple-entry-modal');
const form = dialog?.querySelector('form');
const money = cents => `${(cents / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
if (root && form) {
    let opener;
    dialog.addEventListener('close', () => opener?.focus());
    const cash = Number(root.dataset.cash);
    const courier = Number(root.dataset.courier);
    const balances = JSON.parse(root.dataset.custodyBalances || '{}');
    const amount = form.elements.amount;
    const preview = form.querySelector('.simple-preview');
    const help = form.querySelector('#simple-entry-help');
    const error = form.querySelector('[data-preview-error]');
    const messages = {
        income: 'الإيراد يزود الرصيد المتاح عندك.',
        expense: 'المصروف يتخصم من الرصيد المتاح. اختار التصنيف المناسب.',
        courier_due: 'اكتب المستحق الجديد فقط، وليس إجمالي المستحق عند الشركة.',
        courier_collection: 'المبلغ اللي استلمته يزيد رصيدك المتاح ويتخصم من مستحقات الشحن، ولا يُحسب كإيراد جديد.',
        custody_grant: 'تحويل من الخزنة إلى عهدة الشخص، ولا يُحسب ضمن المصروفات.',
        custody_return: 'إرجاع من عهدة الشخص إلى الخزنة، ولا يُحسب كإيراد جديد.',
    };
    function sync() {
        const type = form.elements.type.value;
        const transfer = type === 'custody_grant' || type === 'custody_return';
        const holderField = form.querySelector('[data-simple-transfer-holder]');
        holderField.hidden = !transfer;
        form.elements.holder_id.disabled = !transfer;
        form.elements.holder_id.required = transfer;
        const source = form.elements.payment_source.value;
        const custodyExpense = type === 'expense' && source.startsWith('custody:');
        const holderId = transfer ? form.elements.holder_id.value : source.split(':')[1];
        const custodyBefore = balances[holderId];
        help.textContent = custodyExpense ? 'يتخصم من عهدة الشخص ويظهر ضمن المصروفات، من غير خصم تاني من الخزنة.' : (messages[type] ?? '');
        const cents = parseCents(amount.value);
        preview.hidden = cents === null || cents <= 0;
        const movement = custodyPreview(cash, custodyBefore ?? 0, cents ?? 0, type === 'custody_grant' ? 'grant' : type === 'custody_return' ? 'return' : 'expense');
        const cashEffect = transfer ? movement.cash - cash : type === 'expense' && !custodyExpense ? -(cents ?? 0) : ['income', 'courier_collection'].includes(type) ? (cents ?? 0) : 0;
        const courierEffect = type === 'courier_due' ? (cents ?? 0) : type === 'courier_collection' ? -(cents ?? 0) : 0;
        form.querySelector('[data-preview-cash]').textContent = money(cash + cashEffect);
        form.querySelector('[data-preview-courier]').textContent = money(courier + courierEffect);
        form.querySelector('[data-preview-courier-row]').hidden = !type.startsWith('courier_');
        form.querySelector('[data-preview-custody-row]').hidden = !transfer && !custodyExpense;
        form.querySelector('[data-preview-custody]').textContent = custodyBefore === undefined ? '—' : money(movement.custody);
        const tooMuchCustody = (custodyExpense || type === 'custody_return') && custodyBefore !== undefined && cents !== null && cents > custodyBefore;
        const tooMuchCash = type === 'custody_grant' && cents !== null && cents > cash;
        const tooMuchCourier = type === 'courier_collection' && cents !== null && cents > courier;
        const invalid = cents === 0 || tooMuchCustody || tooMuchCash || tooMuchCourier;
        const message = cents === 0 ? 'المبلغ لازم يكون أكبر من صفر.' : tooMuchCustody ? 'المبلغ أكبر من المتبقي في عهدة الشخص.' : tooMuchCash ? 'المبلغ أكبر من المتاح بالخزنة الرئيسية.' : 'التحصيل أكبر من المستحق عند شركة الشحن. راجع المبلغ.';
        error.hidden = !invalid;
        error.textContent = invalid ? message : '';
        preview.classList.toggle('is-invalid', invalid);
        amount.setCustomValidity(invalid ? message : '');
    }
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    form.addEventListener('reset', () => queueMicrotask(sync));
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-modal-open="simple-entry-modal"]');
        if (!trigger) return;
        const parent = trigger.closest('dialog');
        opener = parent && parent !== dialog ? document.querySelector('.page-header [data-modal-open="simple-entry-modal"]') : trigger;
        if (parent && parent !== dialog) parent.close();
        setTimeout(() => {
            const type = trigger.dataset.simpleChoose;
            if (type && [...form.elements.type.options].some(option => option.value === type)) {
                form.elements.type.value = type;
                form.elements.type.dispatchEvent(new Event('change', { bubbles: true }));
            }
            sync();
        }, 0);
    });
    sync();
}
const adjustment = document.querySelector('#simple-courier-adjustment form');
if (root && adjustment) {
    const target = adjustment.elements.target_balance;
    const sync = () => {
        const value = parseCents(target.value);
        adjustment.querySelector('[data-adjustment-difference]').textContent = value === null ? '—' : money(value - Number(root.dataset.courier));
    };
    adjustment.addEventListener('input', sync);
    adjustment.addEventListener('reset', () => queueMicrotask(sync));
    sync();
}
