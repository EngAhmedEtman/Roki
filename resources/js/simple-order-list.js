const list = document.querySelector('[data-simple-order-list]');

if (list) {
    let saving = false;
    const feedback = list.querySelector('[data-list-feedback]');
    const message = (text, error = false, refresh = false) => {
        feedback.hidden = false;
        feedback.dataset.kind = error ? 'error' : 'success';
        feedback.querySelector('[data-list-message]').textContent = text;
        feedback.querySelector('[data-list-refresh]').hidden = !refresh;
    };
    const selection = () => {
        const boxes = [...list.querySelectorAll('[data-track-order]')];
        const checked = boxes.filter(box => box.checked).length;
        const form = list.querySelector('[data-aramex-bulk]');
        if (!form) return;
        form.querySelector('[data-select-all-wrap]').hidden = boxes.length === 0;
        const all = form.querySelector('[data-select-all]');
        all.checked = boxes.length > 0 && checked === boxes.length;
        all.indeterminate = checked > 0 && checked < boxes.length;
        form.querySelector('[data-selection-count]').textContent = checked ? `${checked} طلب محدد` : (boxes.length ? 'حدّد طلبات للاستعلام المجمع' : 'أضف كود أراميكس للطلبات للاستعلام');
        form.querySelector('[data-bulk-count]').textContent = checked ? `(${checked})` : '';
        form.querySelector('[data-selection-clear]').hidden = checked === 0;
        form.querySelector('[type=submit]').disabled = checked === 0;
    };
    const enhance = () => {
        list.querySelectorAll('[data-simple-status-form] button[type=submit]').forEach(button => { button.hidden = true; });
        selection();
    };
    const refreshResults = async (focusId) => {
        const url = new URL(window.location.href);
        url.searchParams.set('view', list.dataset.view);
        const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
        if (!response.ok || response.redirected) throw new Error('refresh');
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = html.querySelector('[data-order-results]');
        if (!next) throw new Error('refresh');
        const selected = new Set([...list.querySelectorAll('[data-track-order]:checked')].map(box => box.value));
        list.querySelector('[data-order-results]').replaceWith(next);
        list.querySelectorAll('[data-track-order]').forEach(box => { box.checked = selected.has(box.value); });
        enhance();
        const focus = list.querySelector(`[data-order-id="${focusId}"] [name=status]`) || list.querySelector('#simple-status-filter');
        focus?.focus({ preventScroll: true });
    };
    const saveStatus = async (form) => {
        if (saving || form.dataset.stale) return;
        const select = form.querySelector('[name=status]');
        if (select.value === form.dataset.orderStatus) return;
        const data = new FormData(form);
        const row = form.closest('[data-order-id]');
        saving = true;
        list.setAttribute('aria-busy', 'true');
        list.querySelectorAll('[data-simple-status-form] select').forEach(field => { field.disabled = true; });
        message('جارٍ حفظ حالة الطلب…');
        try {
            const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const result = await response.json();
            if (!response.ok || !result.status || !Number.isInteger(result.version)) {
                throw new Error(result.errors ? Object.values(result.errors).flat()[0] : 'تعذّر تأكيد حفظ الحالة. حدّث القائمة قبل المحاولة مرة أخرى.');
            }
            form.dataset.orderStatus = result.status;
            form.querySelector('[name=version]').value = result.version;
            select.value = result.status;
            row.dataset.state = result.status;
            row.querySelector('[data-remaining-label]').textContent = result.status === 'collected' ? 'تم تحصيل الباقي' : 'المتبقي';
            try {
                await refreshResults(row.dataset.orderId);
                message(`تم تحديث حالة الطلب: ${result.label}`);
            } catch {
                message('تم حفظ الحالة. حدّث القائمة لإظهار أحدث ترتيب وبيانات.', false, true);
            }
        } catch (error) {
            form.dataset.stale = 'true';
            select.value = form.dataset.orderStatus;
            message(error instanceof SyntaxError || error instanceof TypeError ? 'تعذّر تأكيد حفظ الحالة. حدّث القائمة قبل المحاولة مرة أخرى.' : error.message, true, true);
        } finally {
            saving = false;
            list.removeAttribute('aria-busy');
            list.querySelectorAll('[data-simple-status-form] select').forEach(field => { field.disabled = Boolean(field.form.dataset.stale); });
        }
    };
    list.addEventListener('change', event => {
        if (event.target.matches('[data-simple-status-form] select')) saveStatus(event.target.form);
        if (event.target.matches('[data-select-all]')) {
            list.querySelectorAll('[data-track-order]').forEach(box => { box.checked = event.target.checked; });
        }
        if (event.target.matches('[data-track-order], [data-select-all]')) selection();
    });
    list.addEventListener('click', event => {
        if (event.target.closest('[data-selection-clear]')) {
            list.querySelectorAll('[data-track-order]').forEach(box => { box.checked = false; });
            selection();
        }
    });
    list.addEventListener('submit', event => {
        if (event.target.matches('[data-simple-status-form]')) {
            event.preventDefault();
            saveStatus(event.target);
        }
        if (event.target.matches('[data-aramex-bulk]') && !list.querySelector('[data-track-order]:checked')) event.preventDefault();
    });
    enhance();
}
