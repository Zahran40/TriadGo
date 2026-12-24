// Shared behaviour of every page (night mode is in layouts/theme.blade.php): mobile menu, logout and notifications.
(function () {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value || '';

    // Text from users must be escaped before it goes into innerHTML
    window.escapeHtml = (value) => String(value ?? '').replace(/[&<>"'`]/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;', '`': '&#96;' })[c]);

    /* ---------- Requests and dialogs ---------- */
    async function send(url, body = null, method = 'POST') {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: body ? JSON.stringify(body) : undefined,
        }).catch(() => { throw new Error('No connection. Check your internet and try again.'); });
        const data = await response.json().catch(() => ({}));
        if (response.status === 419) throw new Error('Your session has expired. Reload the page and try again.');
        if (!response.ok || data.success === false) {
            throw new Error(Object.values(data.errors ?? {}).flat()[0] || data.message || 'Something went wrong. Please try again.');
        }
        return data;
    }

    window.site = {
        send,
        get: (url) => send(url, null, 'GET'),
        confirm: (title, text) => Swal.fire({
            title, text, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes', cancelButtonText: 'Cancel',
        }).then((result) => result.isConfirmed),
        success: (text) => Swal.fire({ icon: 'success', title: 'Done', text }),
        error: (text) => Swal.fire({ icon: 'error', title: 'Sorry', text }),
    };

    /* ---------- Mobile menu ---------- */
    const sidebar = document.getElementById('mobileSidebar');
    document.getElementById('openSidebarBtn')?.addEventListener('click', () => sidebar?.classList.remove('hidden'));
    sidebar?.addEventListener('click', (e) => {
        if (e.target === sidebar || e.target.closest('#closeSidebar, a')) sidebar.classList.add('hidden');
    });

    /* ---------- Logout ---------- */
    document.querySelectorAll('#logoutBtn, #logoutBtnMobile').forEach((button) => button.addEventListener('click', () => {
        const submit = () => button.closest('form').submit();
        if (!window.Swal) return submit();
        Swal.fire({
            title: 'Logout?',
            text: 'Are you sure you want to logout?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#eea133',
            confirmButtonText: 'Logout',
        }).then((result) => { if (result.isConfirmed) submit(); });
    }));

    /* ---------- Notifications ---------- */
    const bell = document.getElementById('notificationBell');
    if (!bell) return;

    const panel = document.getElementById('notificationPanel');
    const list = document.getElementById('notificationList');
    const badge = document.getElementById('notificationCount');
    const request = (url, method = 'GET') => fetch(url, {
        method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
    }).then((r) => (r.ok ? r.json() : Promise.reject(r)));

    const refreshCount = () => request('/notifications/unread-count').then(({ count }) => {
        badge.textContent = count > 9 ? '9+' : count;
        badge.classList.toggle('hidden', !count);
    }).catch(() => {});

    const message = (text) => {
        list.replaceChildren(Object.assign(document.createElement('p'), { textContent: text, className: 'p-4 text-sm text-gray-500' }));
    };

    function showNotifications(items) {
        if (!items.length) return message('You have no notifications yet.');
        list.replaceChildren(...items.map((n) => {
            const item = document.createElement(n.url ? 'a' : 'div');
            item.className = 'notification-item' + (n.is_read ? '' : ' unread');
            if (n.url) item.href = n.url;
            const title = Object.assign(document.createElement('strong'), { textContent: n.title });
            const text = Object.assign(document.createElement('div'), { textContent: n.message });
            const time = Object.assign(document.createElement('time'), { textContent: n.time || '' });
            item.append(title, text, time);
            item.addEventListener('click', () => {
                if (!n.is_read) fetch(`/notifications/${n.id}/read`, { method: 'POST', keepalive: true, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            });
            return item;
        }));
    }

    bell.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        bell.setAttribute('aria-expanded', String(!panel.hidden));
        if (panel.hidden) return;
        message('Loading...');
        request('/notifications').then(showNotifications).catch(() => message('Notifications could not be loaded.'));
    });
    document.getElementById('notificationReadAll').addEventListener('click', () => {
        request('/notifications/mark-all-read', 'POST').then(() => {
            list.querySelectorAll('.unread').forEach((item) => item.classList.remove('unread'));
            refreshCount();
        }).catch(() => {});
    });
    document.addEventListener('click', (e) => { if (!panel.hidden && !e.target.closest('#notifications')) panel.hidden = true; });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') panel.hidden = true; });
    refreshCount();
})();
