// PanipOne client-side helpers

document.addEventListener('DOMContentLoaded', () => {
    const sidebar  = document.getElementById('sidebar');
    const toggle   = document.getElementById('sidebarToggle');
    const backdrop = document.getElementById('sidebarBackdrop');

    const open  = () => {
        if (sidebar)  sidebar.classList.remove('-translate-x-full');
        if (backdrop) backdrop.classList.remove('hidden');
    };
    const close = () => {
        if (sidebar)  sidebar.classList.add('-translate-x-full');
        if (backdrop) backdrop.classList.add('hidden');
    };
    if (toggle)   toggle.addEventListener('click', open);
    if (backdrop) backdrop.addEventListener('click', close);

    // Promote any server-rendered flash messages into transient toasts
    const toastStack = document.getElementById('toastStack');
    if (toastStack) {
        document.querySelectorAll('.flash-toast').forEach((el) => {
            const kind = el.dataset.toast || 'info';
            const msg  = el.dataset.toastMessage || el.textContent.trim();
            showToast(msg, kind);
        });
    }

    // Auto-hide legacy flash blocks after 6s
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

    // Real-time validation: highlight required fields as user types
    document.querySelectorAll('form input[required], form select[required], form textarea[required]').forEach(el => {
        el.addEventListener('blur',  () => validateField(el));
        el.addEventListener('input', () => validateField(el));
    });
});

function validateField(el) {
    if (el.checkValidity()) {
        el.classList.remove('border-red-500','ring-1','ring-red-300');
        el.classList.add('border-slate-300');
    } else {
        el.classList.add('border-red-500','ring-1','ring-red-300');
        el.classList.remove('border-slate-300');
    }
}

function showToast(message, kind = 'info') {
    const host = document.getElementById('toastStack');
    if (!host) return;
    const colors = {
        success: 'bg-green-600',
        error:   'bg-red-600',
        info:    'bg-blue-600',
        warning: 'bg-amber-600',
    };
    const icon = { success: 'check-circle', error: 'alert-circle', info: 'info', warning: 'alert-triangle' }[kind] || 'info';
    const el = document.createElement('div');
    el.className = `toast-pop max-w-sm rounded-xl shadow-lg text-white px-4 py-3 text-sm flex items-start gap-2 ${colors[kind] || colors.info}`;
    el.innerHTML = `<i class="lucide lucide-${icon} mt-0.5"></i><span class="flex-1">${escapeHtml(message)}</span><button class="opacity-80 hover:opacity-100" aria-label="Close">&times;</button>`;
    el.querySelector('button').addEventListener('click', () => el.remove());
    host.appendChild(el);
    setTimeout(() => { el.style.transition = 'opacity .3s'; el.style.opacity = '0'; setTimeout(() => el.remove(), 350); }, 5000);
}

function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
}
