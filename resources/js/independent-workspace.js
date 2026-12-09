document.addEventListener('livewire:navigating', () => {
    document.getElementById('admin-sidebar')?.classList.remove('is-open');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (backdrop) backdrop.hidden = true;
    document.body.style.overflow = '';
});
document.addEventListener('livewire:navigated', () => {
    document.querySelectorAll('.app-nav__link').forEach(link => {
        const path = new URL(link.href, location.origin).pathname;
        const current = location.pathname === path || (path !== '/admin' && location.pathname.startsWith(`${path}/`));
        if (current) link.setAttribute('aria-current','page'); else link.removeAttribute('aria-current');
    });
    window.lucide?.createIcons();
});
document.addEventListener('click', event => {
    const button = event.target.closest('[data-workspace-create]');
    if (!button) return;
    event.preventDefault();
    button.closest('dialog')?.close();
    window.dispatchEvent(new CustomEvent('independent-create'));
});
window.addEventListener('independent-download', event => {
    const url = new URL(event.detail.url, location.origin);
    if (url.origin !== location.origin) return;
    const link = document.createElement('a');
    link.href = url.href; link.setAttribute('download','');
    document.body.append(link); link.click(); link.remove();
});
window.addEventListener('independent-order-status-updated', event => {
    setTimeout(() => document.querySelector(`[data-order-id="${event.detail.id}"] select`)?.focus({preventScroll:true}),0);
});
