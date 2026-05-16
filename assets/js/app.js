// PanipOne client-side helpers

document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('sidebar');
    const toggle  = document.getElementById('sidebarToggle');
    const backdrop= document.getElementById('sidebarBackdrop');

    const open = () => {
        sidebar.classList.remove('-translate-x-full');
        backdrop.classList.remove('hidden');
    };
    const close = () => {
        sidebar.classList.add('-translate-x-full');
        backdrop.classList.add('hidden');
    };
    if (toggle) toggle.addEventListener('click', open);
    if (backdrop) backdrop.addEventListener('click', close);

    // Auto-hide flash after 6s
    document.querySelectorAll('[data-flash]').forEach(el => {
        setTimeout(() => el.style.display = 'none', 6000);
    });

    // Confirm-action helper (data-confirm="message")
    document.querySelectorAll('form[data-confirm], a[data-confirm]').forEach(el => {
        el.addEventListener('click', (e) => {
            const msg = el.getAttribute('data-confirm');
            if (!confirm(msg)) e.preventDefault();
        }, { capture: true });
        if (el.tagName === 'FORM') {
            el.addEventListener('submit', (e) => {
                const msg = el.getAttribute('data-confirm');
                if (!confirm(msg)) e.preventDefault();
            });
        }
    });
});
