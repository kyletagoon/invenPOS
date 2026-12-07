const frontend_notifications = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    const URL_LIST = frontend_notifications.listUrl;
    const URL_SEEN = frontend_notifications.seenUrl;
    const CSRF = frontend_notifications.csrf;
    const wrap = document.getElementById('bellWrap');
    const badge = document.getElementById('bellBadge');
    const list = document.getElementById('bellList');

    const ICONS = {
        low:      { color: '#dc3545', glyph: '!' },
        pending:  { color: '#f0ad00', glyph: '…' },
        approved: { color: '#198754', glyph: '✓' },
        rejected: { color: '#6c757d', glyph: '✕' },
        event:    { color: '#6f42c1', glyph: '★' },
        damaged:  { color: '#fd7e14', glyph: '⚠' },
    };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let data = { unread: 0, items: [] };
    let loadVersion = 0;

    function setBadge(n) {
        badge.textContent = n > 9 ? '9+' : n;
        badge.classList.toggle('d-none', n < 1);
    }

    function render() {
        if (!data.items.length) {
            list.innerHTML = '<div class="text-center text-muted py-4">No notifications.</div>';
            return;
        }
        list.innerHTML = data.items.map(i => {
            const ic = ICONS[i.type] || ICONS.low;

            return `
            <a href="${esc(i.url)}" class="dropdown-item py-3 border-bottom" style="display: grid; grid-template-columns: auto 1fr auto; gap: 15px; align-items: center; white-space: normal;">
                <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                      style="width: 38px; height: 38px; border: 2px solid ${ic.color}; color: ${ic.color}; font-size: 1.2rem; line-height: 1;">
                    ${ic.glyph}
                </div>
                <div>
                    <div class="fw-semibold ${i.unread ? 'text-dark' : 'text-secondary'}">${esc(i.title)}</div>
                    <div class="text-muted mt-1" style="font-size: 0.8rem; line-height: 1.3;">${esc(i.body)}</div>
                    <div class="text-muted mt-1" style="font-size: 0.7rem;">${esc(i.ago)}</div>
                </div>
                ${i.unread ? '<span class="rounded-circle bg-primary flex-shrink-0" style="width: 8px; height: 8px;"></span>' : '<span></span>'}
            </a>`;
        }).join('');
    }

    async function load() {
        const version = ++loadVersion;
        try {
            const res = await fetch(URL_LIST, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const feed = await res.json();
            if (version !== loadVersion) return;
            data = feed;
            setBadge(data.unread);
            render();
        } catch (e) {}
    }

    wrap.addEventListener('show.bs.dropdown', async () => {
        if (!data.items.length) await load();
        const unread = data.items.filter(item => item.unread);
        if (!unread.length) return;
        const decisions = unread.filter(item => item.unique_id.startsWith('req_') && ['approved', 'rejected'].includes(item.type));
        const notices = unread.filter(item => item.unique_id.startsWith('db_'));
        try {
            const response = await fetch(URL_SEEN, {
                method: 'POST',
                keepalive: true,
                headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    notification_ids: notices.map(item => item.id),
                    request_ids: decisions.map(item => item.id),
                }),
            });
            if (response.ok) await load();
        } catch (e) {}
    });
    wrap.addEventListener('hidden.bs.dropdown', load);

    load();
    setInterval(() => { if (!document.hidden) load(); }, 15000);
})();
