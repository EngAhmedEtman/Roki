import Sortable from 'sortablejs';
import '../css/design-order.css';

const form = document.querySelector('#design-order-form');
if (form) {
    const list = form.querySelector('#design-order-list');
    const status = form.querySelector('#order-status');
    const save = form.querySelector('.order-save');
    const initialOrder = [...list.querySelectorAll('[data-id]')].map(item => item.dataset.id).join(',');
    let dirty = false;

    function update(message) {
        const items = [...list.querySelectorAll('.order-item')];
        dirty = items.map(item => item.dataset.id).join(',') !== initialOrder;
        save.classList.toggle('is-dirty', dirty);
        items.forEach((item, index) => {
            item.querySelector('[data-move="up"]').disabled = index === 0;
            item.querySelector('[data-move="down"]').disabled = index === items.length - 1;
        });
        if (message) status.textContent = message + (dirty ? ' اضغط حفظ الترتيب لتطبيقه على الموقع.' : ' رجعت للترتيب المحفوظ.');
    }

    function move(item, direction) {
        const sibling = direction === 'up' ? item.previousElementSibling : item.nextElementSibling;
        if (!sibling) return;
        if (direction === 'up') list.insertBefore(item, sibling);
        else list.insertBefore(sibling, item);
        update('تم تحريك ' + item.querySelector('strong').textContent + '.');
    }

    new Sortable(list, {
        handle: '.order-handle',
        draggable: '.order-item',
        direction: 'vertical',
        animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 180,
        ghostClass: 'order-ghost',
        chosenClass: 'order-chosen',
        onEnd: () => update('اتغيّر ترتيب التصميمات.'),
    });

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-move]');
        if (button) move(button.closest('.order-item'), button.dataset.move);
    });
    list.addEventListener('keydown', event => {
        if (!event.target.closest('.order-handle') || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        move(event.target.closest('.order-item'), event.key === 'ArrowUp' ? 'up' : 'down');
    });
    window.addEventListener('beforeunload', event => {
        if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('submit', () => {
        dirty = false;
        save.disabled = true;
        save.textContent = 'جاري الحفظ…';
    });
    update();
}
