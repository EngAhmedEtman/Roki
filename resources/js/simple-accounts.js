import { parseCents } from './finance-math.js';

const root = document.querySelector('[data-simple-accounts]');
const form = root?.querySelector('#simple-entry-form');
if (form) {
    const cash = Number(root.dataset.cash);
    const courier = Number(root.dataset.courier);
    const amount = form.elements.amount;
    const preview = form.querySelector('.simple-preview');
    const help = form.querySelector('#simple-entry-help');
    const error = form.querySelector('[data-preview-error]');
    const messages = {
        income: 'الإيراد يزود الرصيد المتاح عندك.',
        expense: 'المصروف يتخصم من الرصيد المتاح. اختار التصنيف المناسب.',
        courier_due: 'اكتب المستحق الجديد فقط، وليس إجمالي المستحق. يزيد المبلغ عند الشحن ولا يغير الرصيد المتاح.',
        courier_collection: 'المبلغ اللي استلمته يزيد رصيدك المتاح ويتخصم من مستحقات الشحن، ولا يُحسب كإيراد جديد.',
    };
    const money = cents => `${(cents / 100).toLocaleString('en-US', { maximumFractionDigits: 2 })} ج.م`;
    function sync() {
        const type = form.elements.type.value;
        help.textContent = messages[type] ?? '';
        const cents = parseCents(amount.value);
        preview.hidden = cents === null || cents <= 0;
        const cashEffect = type === 'expense' ? -(cents ?? 0) : ['income', 'courier_collection'].includes(type) ? (cents ?? 0) : 0;
        const courierEffect = type === 'courier_due' ? (cents ?? 0) : type === 'courier_collection' ? -(cents ?? 0) : 0;
        form.querySelector('[data-preview-cash]').textContent = money(cash + cashEffect);
        form.querySelector('[data-preview-courier]').textContent = money(courier + courierEffect);
        form.querySelector('[data-preview-courier-row]').hidden = !type.startsWith('courier_');
        const invalid = type === 'courier_collection' && cents !== null && cents > courier;
        error.hidden = !invalid;
        error.textContent = invalid ? 'التحصيل أكبر من المستحق عند شركة الشحن. راجع المبلغ.' : '';
        preview.classList.toggle('is-invalid', invalid);
        amount.setCustomValidity(invalid ? 'التحصيل أكبر من المستحق عند شركة الشحن.' : '');
    }
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    document.addEventListener('click', event => {
        const shortcut = event.target.closest('[data-simple-choose]');
        if (!shortcut) return;
        const radio = [...form.querySelectorAll('[name=type]')].find(input => input.value === shortcut.dataset.simpleChoose);
        if (!radio) return;
        event.preventDefault();
        shortcut.closest('dialog')?.close();
        radio.checked = true;
        radio.dispatchEvent(new Event('change', { bubbles: true }));
        form.scrollIntoView({ block: 'start' });
        amount.focus({ preventScroll: true });
    });
    sync();
    form.querySelector('[aria-invalid="true"]')?.focus();
}
