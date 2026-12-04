import { createIcons, icons } from 'lucide';
import { normalizeMoney, parseCents, settlementPreview } from './finance-math.js';
window.lucide = { createIcons: () => createIcons({ icons }) };
createIcons({ icons });
const sidebar = document.querySelector('#admin-sidebar');
const backdrop = document.querySelector('#sidebar-backdrop');
const menu = document.querySelector('#sidebar-open');
function setSidebar(open) { sidebar?.classList.toggle('hidden', !open); backdrop?.classList.toggle('hidden', !open); menu?.setAttribute('aria-expanded', String(open)); (open ? document.querySelector('#sidebar-close') : menu)?.focus(); }
menu?.addEventListener('click', () => setSidebar(true));
document.querySelector('#mobile-more')?.addEventListener('click', () => setSidebar(true));
backdrop?.addEventListener('click', () => setSidebar(false));
document.querySelector('#sidebar-close')?.addEventListener('click', () => setSidebar(false));
document.addEventListener('keydown', e => { if (e.key === 'Escape') setSidebar(false); });
document.querySelector('#quick-add-open')?.addEventListener('click', () => document.querySelector('#quick-add').showModal());
document.addEventListener('submit', e => { if (e.target.dataset.confirm && !confirm(e.target.dataset.confirm)) { e.preventDefault(); return; } e.target.querySelectorAll('[data-money]').forEach(i => i.value = normalizeMoney(i.value)); });
document.querySelectorAll('[data-money]').forEach(i => i.addEventListener('change', () => { i.value = normalizeMoney(i.value); }));
document.querySelectorAll('[data-account]').forEach(i => { const key = `roki-account-${document.querySelector('meta[name="user-id"]')?.content || 'staff'}`; if (!i.value && !i.dataset.fixed) { const last = localStorage.getItem(key); if ([...i.options].some(o => o.value === last)) i.value = last; } i.addEventListener('change', () => localStorage.setItem(key, i.value)); });
let timer, sequence = 0;
document.querySelector('#global-search')?.addEventListener('input', e => { clearTimeout(timer); const q = e.target.value; const current = ++sequence; const target = document.querySelector('#search-results'); target.replaceChildren(); if (q.length < 2) return; timer = setTimeout(async () => { try { const r = await fetch(`/admin/search?q=${encodeURIComponent(q)}`, {headers:{Accept:'application/json'}}); if (!r.ok) return; const rows = await r.json(); if (current !== sequence) return; target.replaceChildren(...rows.map(r => { const a = document.createElement('a'); a.href = r.url; a.textContent = `${r.code} · ${r.name}`; a.className='block p-3'; return a; })); } catch {} },250); });
window.showToast = message => { const p = document.createElement('p'); p.className='ui-success'; p.role='status'; p.textContent=message; document.querySelector('.admin-content')?.prepend(p); };
const settlement = document.querySelector('#courier-settlement-form');
settlement?.addEventListener('input', () => { const expected = [...settlement.querySelectorAll('[data-receivable]:checked')].reduce((v,i)=>v+Number(i.dataset.receivable),0); const received = parseCents(settlement.elements.received?.value || '0'); const p=settlementPreview(expected,received||0); document.querySelector('#courier-preview').textContent=`المتوقع: ${expected/100} · العمولة: ${p.fee/100} · الزيادة: ${p.surplus/100}${p.warning?' · تنبيه: الفرق أكبر من 10%':''}`; });
let supplyIndex=Date.now();
document.querySelector('#add-order-supply')?.addEventListener('click',()=>{const t=document.querySelector('#order-supply-template');document.querySelector('#order-supplies').insertAdjacentHTML('beforeend',t.innerHTML.replaceAll('__SUPPLY__',String(supplyIndex++)));});
document.addEventListener('change',e=>{if(e.target.matches('[data-field="product_id"]')){const row=e.target.closest('[data-item-row]');const option=e.target.selectedOptions[0];if(option.value){row.querySelector('[data-field="title"]').value=option.dataset.title;row.querySelector('[data-field="unit_price"]').value=option.dataset.price;row.dispatchEvent(new Event('input',{bubbles:true}));}}});
document.addEventListener('click',e=>{if(e.target.matches('[data-repeat-add]')){const list=e.target.closest('[data-repeat-list]');const row=list.querySelector('[data-repeat-row]').cloneNode(true);const index=Date.now();row.querySelectorAll('[name]').forEach(i=>{i.name=i.name.replace(/items\[\d+\]/,`items[${index}]`);});list.insertBefore(row,e.target);}if(e.target.matches('[data-repeat-remove]')){const list=e.target.closest('[data-repeat-list]');if(list.querySelectorAll('[data-repeat-row]').length>1)e.target.closest('[data-repeat-row]').remove();}});
document.querySelector('[name="phone"]')?.addEventListener('blur',async e=>{if(!document.querySelector('#customer-order-form'))return;try{const r=await fetch(`/admin/customers/lookup?phone=${encodeURIComponent(e.target.value)}`,{headers:{Accept:'application/json'}});if(!r.ok)return;const c=await r.json();if(c){for(const [field,value]of Object.entries({customer_name:c.name,address:c.address,alternate_phone:c.alternate_phone})){const i=document.querySelector(`[name="${field}"]`);if(i&&!i.value)i.value=value||'';}}}catch{}});

if ('serviceWorker' in navigator && window.isSecureContext) navigator.serviceWorker.register('/sw.js').catch(()=>{});

document.querySelectorAll('[data-range-presets]').forEach(s=>s.addEventListener('change',()=>{const o=s.selectedOptions[0];if(!o.dataset.from)return;s.form.elements.from.value=o.dataset.from;s.form.elements.to.value=o.dataset.to;}));

document.addEventListener('input',e=>{const f=e.target.closest('form');if(f?.elements.type?.value!=='transfer')return;const from=f.elements.from_account_id?.selectedOptions[0];const to=f.elements.to_account_id?.selectedOptions[0];const amount=parseCents(f.elements.amount.value)||0;const fee=parseCents(f.elements.fee.value)||0;const output=f.querySelector('[data-transfer-preview]');if(output&&from?.value&&to?.value)output.textContent=`الرصيد بعد التحويل: ${from.textContent.split(' — ')[0]} ${(Number(from.dataset.balance)-amount-fee)/100} · ${to.textContent.split(' — ')[0]} ${(Number(to.dataset.balance)+amount)/100}`;});
