export const normalizeMoney = value => String(value).trim().replace(/[٠-٩۰-۹]/g, d => String('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹'.indexOf(d) % 10)).replace(/٫/g,'.');
export function parseCents(value) { const v=normalizeMoney(value); if (!/^\d{1,12}(\.\d{1,2})?$/.test(v)) return null; const [w,f='']=v.split('.'); return Number(w)*100+Number(f.padEnd(2,'0')); }
export const transferPreview = (from,to,amount,fee) => ({from:from-amount-fee,to:to+amount});
export const settlementPreview = (expected,received) => ({fee:Math.max(0,expected-received),surplus:Math.max(0,received-expected),warning:Math.abs(expected-received)*10>expected});
export const custodyPreview = (cash, custody, amount, type) => ({cash: cash + (type === 'grant' ? -amount : type === 'return' ? amount : 0), custody: custody + (type === 'grant' ? amount : -amount)});
