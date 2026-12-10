const frontend_notifications = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    const style = document.createElement('link');
    style.rel = 'stylesheet';
    style.href = new URL('../../css/frontend/notifications.css', document.currentScript.src).href;
    document.head.appendChild(style);

    const wrap = document.getElementById('bellWrap');
    const badge = document.getElementById('bellBadge');
    const list = document.getElementById('bellList');
    if (!wrap || !badge || !list) return;
    const menu = wrap.querySelector('.dropdown-menu');
    const header = menu.firstElementChild;
    header.className = 'sc-notification-header';
    header.innerHTML = `
        <div class="sc-notification-heading">
            <strong>Notifications</strong>
            <div class="sc-notification-controls">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="bellRefresh" aria-label="Refresh notifications" title="Refresh notifications">↻</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="bellMarkAll" disabled>Mark all as read</button>
            </div>
        </div>
        <div class="sc-notification-help">Unread first, then newest. Labels show priority.</div>
        <div id="bellStatus" class="sc-notification-status" role="status" aria-live="polite"></div>`;
    const allButton = document.getElementById('bellMarkAll');
    const status = document.getElementById('bellStatus');
    const oldFooter = menu.querySelector(':scope > a');
    const footer = document.createElement('div');
    footer.className = 'sc-notification-footer';
    if (oldFooter) oldFooter.replaceWith(footer);
    else menu.appendChild(footer);

    const esc = value => String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[character]));
    const icons = {out: '!', low: '!', pending: '…', approved: '✓', rejected: '×', event: '★', damaged: '↘', info: 'i'};
    let data = {unread: 0, items: []};
    let loadVersion = 0;
    let marking = false;

    function safeUrl(value) {
        try {
            const url = new URL(value || '#', window.location.href);
            return url.origin === window.location.origin ? url.href : '#';
        } catch { return '#'; }
    }

    function render() {
        const count = Number(data.unread) || 0;
        badge.textContent = count > 9 ? '9+' : String(count);
        badge.classList.toggle('d-none', count < 1);
        allButton.disabled = marking || count === 0;
        allButton.textContent = marking ? 'Marking…' : 'Mark all as read';
        const scroll = list.scrollTop;
        if (!data.items.length) {
            list.innerHTML = '<div class="sc-notification-empty">You’re all caught up.<br>No notifications to show.</div>';
        } else {
            let group = null;
            list.innerHTML = data.items.map((item, index) => {
                const unread = Boolean(item.unread);
                let heading = '';
                if (group !== unread) {
                    group = unread;
                    heading = `<div class="sc-notification-group">${unread ? 'Unread' : 'Read'}</div>`;
                }
                const priority = [1, 2, 3].includes(Number(item.priority)) ? Number(item.priority) : 1;
                return heading + `<a href="${esc(safeUrl(item.url))}" data-notice-index="${index}" class="sc-notification-item level-${priority} ${unread ? 'is-unread' : ''}">
                    <span class="sc-notification-icon" aria-hidden="true">${icons[item.type] || icons.info}</span>
                    <span>
                        <span class="d-block sc-notification-title">${esc(item.title)}</span>
                        <span class="d-block sc-notification-body">${esc(item.body)}</span>
                        <span class="sc-notification-meta">
                            <span class="sc-notification-priority">${esc(item.priority_label || 'Update')}</span>
                            <time datetime="${esc(item.timestamp || '')}">${esc(item.ago)}</time>
                            ${unread ? '<span class="visually-hidden">Unread</span>' : ''}
                        </span>
                    </span>
                    ${unread ? '<span class="sc-notification-dot" aria-hidden="true"></span>' : '<span></span>'}
                </a>`;
            }).join('');
        }
        list.scrollTop = scroll;
        footer.innerHTML = data.requests_url
            ? `<a href="${esc(safeUrl(data.requests_url))}">View requests</a>${data.low_stock_url ? `<a href="${esc(safeUrl(data.low_stock_url))}">View low stock</a>` : ''}`
            : '';
    }

    async function load(force = false) {
        if (marking && !force) return;
        const version = ++loadVersion;
        try {
            const response = await fetch(frontend_notifications.listUrl, {
                headers: {Accept: 'application/json'}, cache: 'no-store'
            });
            if (!response.ok) throw new Error('Could not load notifications.');
            const feed = await response.json();
            if (version !== loadVersion) return;
            if (!Array.isArray(feed.items)) throw new Error('Unexpected notification response.');
            data = feed;
            status.textContent = '';
            render();
        } catch {
            if (version === loadVersion) status.textContent = 'Could not load notifications. Use Refresh to try again.';
        }
    }

    async function mark(body) {
        const response = await fetch(frontend_notifications.seenUrl, {
            method: 'POST', keepalive: true,
            headers: {
                'X-CSRF-TOKEN': frontend_notifications.csrf,
                Accept: 'application/json', 'Content-Type': 'application/json'
            },
            body: JSON.stringify(body)
        });
        if (!response.ok) throw new Error('Could not save read status.');
    }

    function payload(item) {
        const body = {notification_ids: [], request_ids: [], dynamic_reads: []};
        if (item.unique_id.startsWith('db_')) body.notification_ids.push(item.id);
        else if ((data.is_admin || item.unique_id.startsWith('expense_')) && item.version) body.dynamic_reads.push({unique_id: item.unique_id, version: item.version});
        else if (item.unique_id.startsWith('req_')) body.request_ids.push(item.id);
        return body;
    }

    allButton.addEventListener('click', async event => {
        event.stopPropagation();
        if (marking) return;
        marking = true;
        ++loadVersion;
        render();
        try {
            await mark({all: true});
            data = {...data, unread: 0, items: data.items.map(item => ({...item, unread: false}))};
            render();
            await load(true);
            status.textContent = 'All notifications marked as read. Stock and requests are unchanged.';
        } catch {
            status.textContent = 'Could not save read status. Please try again.';
        } finally {
            marking = false;
            render();
        }
    });

    document.getElementById('bellRefresh').addEventListener('click', event => {
        event.stopPropagation();
        load();
    });

    list.addEventListener('click', async event => {
        const link = event.target.closest('[data-notice-index]');
        if (!link) return;
        const item = data.items[Number(link.dataset.noticeIndex)];
        if (!item || !item.unread) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            mark(payload(item)).catch(() => {});
            return;
        }
        event.preventDefault();
        ++loadVersion;
        try { await mark(payload(item)); } catch {}
        window.location.assign(safeUrl(item.url));
    });

    wrap.addEventListener('show.bs.dropdown', () => {
        list.scrollTop = 0;
        load();
    });
    load();
    setInterval(() => { if (!document.hidden) load(); }, 15000);
})();

