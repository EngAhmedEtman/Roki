import { normalizeMoney } from './finance-math.js';
export function toCents(value) {
    value = normalizeMoney(value);
    if (!/^\d{1,8}(\.\d{1,2})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
}

export function orderTotals(items, discount, shipping, paid) {
    const amounts = [discount, shipping, paid].map(toCents);
    if (amounts.some(value => value === null)) return null;
    let subtotal = 0;
    for (const item of items) {
        const quantity = Number(item.quantity), unit = toCents(item.unit_price);
        if (!Number.isSafeInteger(quantity) || quantity < 1 || unit === null) return null;
        subtotal += quantity * unit;
    }
    const total = subtotal - amounts[0] + amounts[1];
    if (![subtotal,total].every(Number.isSafeInteger)) return null;
    return { subtotal, discount:amounts[0], shipping:amounts[1], paid:amounts[2], total, balance:total-amounts[2], valid:amounts[0]<=subtotal && amounts[2]<=total };
}
