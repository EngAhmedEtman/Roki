const formatter = new Intl.NumberFormat('ar-EG', { maximumFractionDigits: 2 });

export function formatAmount(cents) {
    return formatter.format(cents / 100);
}

export function compactDecimal(value) {
    const text = String(value ?? '');
    return text.includes('.') ? text.replace(/0+$/, '').replace(/\.$/, '') : text;
}
