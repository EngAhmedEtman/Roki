// Money stays in integer piastres so quantities do not accumulate rounding errors.
export function calculateQuote(selection, config) {
    const quantity = Number(selection.quantity);
    const minimum = config.minimumQuantity ?? 1;
    if (!Number.isSafeInteger(quantity) || quantity < minimum) return null;
    const tiers = config.tiers ?? [];
    // A shared endpoint belongs to the tier starting at that quantity: 30–50 / 50–100 -> 50 uses the second tier.
    let tier = null;
    for (const candidate of tiers) {
        if (quantity >= candidate.min && quantity <= candidate.max) tier = candidate;
    }
    const lastTier = tiers.at(-1);
    if (lastTier && quantity > lastTier.max) tier = lastTier;
    const prices = { ...config.prices, card: tier?.unitCents ?? null };

    const components = ['card'];
    if (selection.ribbon) components.push('ribbon');
    if (selection.chocolate) components.push('chocolate');
    if (selection.chocolate && selection.sticker) components.push('sticker');

    const items = components.map((key) => {
        const value = prices[key];
        const unitCents = Number.isSafeInteger(value) && value >= 0 ? value : null;
        return { key, unitCents, totalCents: unitCents === null ? null : unitCents * quantity };
    });
    const missingPrices = items.filter((item) => item.unitCents === null).map((item) => item.key);
    if (items.some(item => item.totalCents !== null && !Number.isSafeInteger(item.totalCents))) return null;
    const unitCents = missingPrices.length ? null : items.reduce((total, item) => total + item.unitCents, 0);
    if (unitCents !== null && !Number.isSafeInteger(unitCents * quantity)) return null;

    return { quantity, tier, items, missingPrices, unitCents, totalCents: unitCents === null ? null : unitCents * quantity };
}

export function getQuantityUpgrade(selection, config) {
    const current = calculateQuote(selection, config);
    if (!current || current.totalCents === null) return null;
    const step = current.quantity < 100 ? 50 : current.quantity < 1000 ? 100 : 10 ** Math.max(2, Math.floor(Math.log10(current.quantity)) - 1);
    const candidates = [50, 100, 200, 300, ...(config.tiers ?? []).map(tier => tier.min), (Math.floor(current.quantity / step) + 1) * step];
    const quantity = [...new Set(candidates)].filter(value => value > current.quantity).sort((a, b) => a - b)[0];
    const upgraded = calculateQuote({ ...selection, quantity }, config);
    if (!upgraded || upgraded.totalCents === null) return null;
    return { quantity, extraQuantity: quantity - current.quantity, differenceCents: upgraded.totalCents - current.totalCents, totalCents: upgraded.totalCents, cheaperUnit: upgraded.unitCents < current.unitCents };
}

export function setupPricing({ onOpen = () => {} } = {}) {
    const dialog = document.querySelector('#pricing-dialog');
    if (!dialog) return;
    const form = dialog.querySelector('#pricing-form');
    const config = JSON.parse(dialog.dataset.pricingConfig);
    const labels = { card: 'الكارت المطبوع', ribbon: 'الفيونكة', chocolate: 'الشوكولاتة', sticker: 'استيكر الشوكولاتة' };
    const numberFormat = new Intl.NumberFormat('ar-EG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = (cents) => cents === null ? 'لم يحدد' : `${numberFormat.format(cents / 100)} ${config.currency}`;
    const quantityInput = form.querySelector('#pricing-quantity');
    const chocolate = form.elements.chocolate;
    const sticker = form.elements.sticker;
    const order = dialog.querySelector('#pricing-order');
    const defaultOrderUrl = order.getAttribute('href');
    let opener;

    function update() {
        const preset = form.elements.quantity_preset.value;
        const custom = preset === 'custom';
        form.querySelector('#custom-quantity-field').hidden = !custom;
        quantityInput.disabled = !custom;
        sticker.disabled = !chocolate.checked;
        if (!chocolate.checked) sticker.checked = false;
        dialog.querySelector('#sticker-hint').textContent = chocolate.checked
            ? 'استيكر مخصص على غلاف الشوكولاتة'
            : 'اختار الشوكولاتة الأول عشان تضيف الاستيكر';
        const selection = {
            quantity: custom ? quantityInput.value : preset,
            ribbon: form.elements.ribbon.checked,
            chocolate: chocolate.checked,
            sticker: sticker.checked,
        };
        const quote = calculateQuote(selection, config);
        const upgrade = getQuantityUpgrade(selection, config);
        const upgradePanel = dialog.querySelector('#quantity-upgrade');
        upgradePanel.hidden = !upgrade;
        if (upgrade) {
            dialog.querySelector('#quantity-upgrade-text').textContent = upgrade.differenceCents > 0
                ? `زوّد ${money(upgrade.differenceCents)} وخد ${upgrade.extraQuantity} كارت زيادة${upgrade.cheaperUnit ? '، بسعر أقل للكارت الواحد' : ''}.`
                : upgrade.differenceCents === 0
                    ? `خد ${upgrade.extraQuantity} كارت زيادة بنفس الإجمالي!`
                    : `خد ${upgrade.extraQuantity} كارت زيادة ووفّر ${money(-upgrade.differenceCents)} من الإجمالي!`;
            const upgradeButton = dialog.querySelector('#quantity-upgrade-button');
            upgradeButton.textContent = `خلّيهم ${upgrade.quantity}`;
            upgradeButton.dataset.quantity = upgrade.quantity;
        }

        quantityInput.setAttribute('aria-invalid', String(!quote));
        form.querySelector('#quantity-error').hidden = Boolean(quote);
        const items = dialog.querySelector('#receipt-items');
        items.replaceChildren();
        if (quote) {
            for (const item of quote.items) {
                const row = document.createElement('div');
                const name = document.createElement('dt');
                const price = document.createElement('dd');
                const detail = document.createElement('small');
                name.textContent = labels[item.key];
                detail.textContent = `${quote.quantity} × ${money(item.unitCents)}`;
                name.append(detail);
                price.textContent = money(item.totalCents);
                row.append(name, price);
                items.append(row);
            }
        }
        dialog.querySelector('#receipt-quantity').textContent = quote ? `${quote.quantity} كارت` : '—';
        dialog.querySelector('#receipt-unit').textContent = quote ? money(quote.unitCents) : '—';
        dialog.querySelector('#receipt-total').textContent = quote ? money(quote.totalCents) : '—';
        dialog.querySelector('#pricing-footer-total').textContent = quote ? money(quote.totalCents) : '—';
        dialog.querySelector('#pricing-footer-quantity').textContent = quote ? `${quote.quantity} كارت` : '';
        dialog.querySelector('#receipt-tier').textContent = quote?.tier
            ? `سعر شريحة ${quote.tier.min}–${quote.tier.max} كارت${quote.quantity > quote.tier.max ? '، ويستمر للكميات الأكبر' : ''}`
            : '';
        dialog.querySelector('#pricing-note').textContent = !quote
            ? `أقل كمية للطلب ${config.minimumQuantity} كارت. اكتب عدد صحيح عشان نحسب السعر.`
            : quote.missingPrices.length
                ? 'بعض الأسعار لسه ما اتحددتش. تواصل معانا لتأكيد التسعيرة.'
                : 'الأسعار بالجنيه المصري، ولا تشمل الشحن.';
        order.setAttribute('aria-disabled', String(!quote));
        order.tabIndex = quote ? 0 : -1;
        if (quote && dialog.dataset.whatsapp) {
            const message = [
                'مرحباً، أريد طلب توزيعات بهذه التفاصيل:',
                `الكمية: ${quote.quantity} كارت`,
                `النوع: ${chocolate.checked ? 'كارت بشوكولاتة' : 'كارت فارغ'}`,
                ...quote.items.map((item) => `${labels[item.key]}: ${money(item.unitCents)} / قطعة`),
                `الإجمالي: ${quote.totalCents === null ? 'بانتظار تأكيد التسعير' : money(quote.totalCents)}`,
                'الإجمالي بدون الشحن — الشحن حسب المنطقة',
                ...(config.shippingRates ?? []).map((rate, index) => `${rate.label || `مجموعة مناطق ${index + 1}`}: ${money(rate.cents)}`),
                window.location.origin + window.location.pathname,
            ].join('\n');
            order.href = `https://wa.me/${dialog.dataset.whatsapp}?text=${encodeURIComponent(message)}`;
        } else order.setAttribute('href', defaultOrderUrl);
    }

    form.addEventListener('submit', (event) => event.preventDefault());
    dialog.querySelector('#quantity-upgrade-button').addEventListener('click', event => {
        const quantity = event.currentTarget.dataset.quantity;
        const preset = [...form.querySelectorAll('[name="quantity_preset"]')].find(input => input.value === quantity);
        form.elements.quantity_preset.value = preset ? quantity : 'custom';
        quantityInput.value = quantity;
        update();
    });
    form.addEventListener('input', update);
    form.addEventListener('change', (event) => {
        if (event.target.name === 'card_type') chocolate.checked = event.target.value === 'chocolate';
        if (event.target.name === 'chocolate') form.elements.card_type.value = chocolate.checked ? 'chocolate' : 'empty';
        update();
        if (event.target.name === 'quantity_preset' && event.target.value === 'custom') quantityInput.focus();
    });
    order.addEventListener('click', (event) => {
        if (order.getAttribute('aria-disabled') === 'true') event.preventDefault();
        if (!dialog.dataset.whatsapp && defaultOrderUrl === '#contact') dialog.close();
    });
    document.querySelectorAll('[data-open-pricing]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelector('.floating-pricing')?.classList.add('prompt-dismissed');
            try { sessionStorage.setItem('pricing-discovered', '1'); } catch {}
            opener = button;
            update();
            dialog.showModal();
            onOpen();
            document.body.classList.add('pricing-is-open');
        });
    });
    const floatingPricing = document.querySelector('.floating-pricing');
    try {
        if (sessionStorage.getItem('pricing-discovered')) floatingPricing?.classList.add('prompt-dismissed');
        if (!sessionStorage.getItem('pricing-invited')) {
            sessionStorage.setItem('pricing-invited', '1');
            setTimeout(() => {
                if (!dialog.open && !floatingPricing?.classList.contains('prompt-dismissed')) floatingPricing?.classList.add('is-inviting');
            }, 2500);
        }
    } catch {}
    dialog.querySelector('[data-close-pricing]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) return;
        const bounds = dialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        document.body.classList.remove('pricing-is-open');
        opener?.focus({ preventScroll: true });
    });
    update();
}
