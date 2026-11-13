<!DOCTYPE html>
<html lang="en" data-bs-theme="{{ auth()->check() ? (auth()->user()->theme ?: 'light') : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'InvenPOS') - InvenPOS</title>
    @auth
    <script>
        try {
            var t = localStorage.getItem('invenpos_theme_{{ auth()->id() }}');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-bs-theme', t);
        } catch (e) {}
    </script>
    @endauth
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
     @auth @include('partials.back-guard') @endauth
    <link rel="stylesheet" href="{{ asset('css/dark-fix.css') }}">
</head>
<body class="bg-body-tertiary">
@php
    // FIXED: Define the variable if it wasn't passed by the controller
    $lowStockCount = $lowStockCount ?? 0;

    $isAdminUser = auth()->check() && auth()->user()->hasRole('admin');
    $pendingRequests = $isAdminUser ? \App\Models\StockRequest::where('status', 'pending')->count() : 0;
    $showBell = auth()->check() && ! auth()->user()->must_change_password;
    $scanJs = public_path('js/invenscan.js');
    $scanVersion = file_exists($scanJs) ? filemtime($scanJs) : 1;

    $navOn = fn (...$names) => request()->routeIs(...$names) ? 'active' : '';
    $invAlerts = $lowStockCount + $pendingRequests;
@endphp
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4" data-bs-theme="dark">
    <div class="container">
        <a class="navbar-brand" href="{{ route('dashboard') }}">InvenPOS</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <div class="navbar-nav me-auto">
                <a class="nav-link {{ $navOn('dashboard') }}" href="{{ route('dashboard') }}">Dashboard</a>
                <a class="nav-link {{ $navOn('pos.*') }}" href="{{ route('pos.index') }}">POS</a>
                <a class="nav-link {{ $navOn('exchange.*') }}" href="{{ route('exchange.index') }}">Exchange</a>
                <a class="nav-link {{ $navOn('receipts.*') }}" href="{{ route('receipts.index') }}">Receipts</a>

                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle {{ $navOn('products.*', 'categories.*', 'low-stock.*', 'stock-requests.*', 'damaged.*') }}" href="#" data-bs-toggle="dropdown">
                        Inventory @if ($invAlerts > 0)<span class="badge bg-danger">{{ $invAlerts }}</span>@endif
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('products.index') }}">Products</a></li>
                        <li><a class="dropdown-item" href="{{ route('categories.index') }}">Categories</a></li>
                        <li><a class="dropdown-item" href="{{ route('low-stock.index') }}">
                            Low stock @if ($lowStockCount > 0)<span class="badge bg-danger">{{ $lowStockCount }}</span>@endif
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="{{ route('stock-requests.index') }}">
                            {{ $isAdminUser ? 'Stock approvals' : 'My stock requests' }}
                            @if ($pendingRequests > 0)<span class="badge bg-warning text-dark">{{ $pendingRequests }}</span>@endif
                        </a></li>
                        <li><a class="dropdown-item" href="{{ route('damaged.index') }}">Damaged products</a></li>
                    </ul>
                </div>

                <a class="nav-link {{ $navOn('activity.*') }}" href="{{ route('activity.index') }}">{{ $isAdminUser ? 'Activity' : 'My activity' }}</a>

                @role('admin')
                    <a class="nav-link {{ $navOn('reports.*') }}" href="{{ route('reports.index') }}">Reports</a>

                    <div class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle {{ $navOn('discounts.*', 'events.*', 'expenses.*', 'admin.*') }}" href="#" data-bs-toggle="dropdown">Manage</a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('discounts.index') }}">Discount shortcuts</a></li>
                            <li><a class="dropdown-item" href="{{ route('events.index') }}">Events</a></li>
                            <li><a class="dropdown-item" href="{{ route('expenses.index') }}">Expenses</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="{{ route('admin.users.index') }}">Employees</a></li>
                        </ul>
                    </div>
                @endrole
            </div>

            @if ($showBell)
            <button type="button" class="btn btn-outline-light btn-sm me-3" data-bs-toggle="modal" data-bs-target="#remitModal">Remit cash</button>

            <div class="dropdown me-3" id="bellWrap">
                <button type="button" id="bellBtn" class="btn btn-dark position-relative rounded-circle p-0 d-flex align-items-center justify-content-center"
                        style="width:40px;height:40px" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Notifications">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M8 16a2 2 0 0 0 2-2H6a2 2 0 0 0 2 2zm.995-14.901a1 1 0 1 0-1.99 0A5.002 5.002 0 0 0 3 6c0 1.098-.5 6-2 7h14c-1.5-1-2-5.902-2-7 0-2.42-1.72-4.44-4.005-4.901z"/>
                    </svg>
                    <span id="bellBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="width:380px;max-width:92vw" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
                    <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <strong class="fs-6">Notifications</strong>
                    </div>
                    <div id="bellList" style="max-height:420px;overflow-y:auto"></div>
                    <a class="dropdown-item text-center text-primary py-2 border-top fw-semibold" href="{{ route('low-stock.index') }}">See all low stock</a>
                </div>
            </div>
            @endif

            @auth
            <div class="dropdown">
                <button type="button" class="btn p-0 border-0 d-flex align-items-center gap-2 text-white" data-bs-toggle="dropdown" aria-expanded="false" title="Account">
                    @include('partials.avatar', ['user' => auth()->user(), 'size' => 36])
                    <span class="d-none d-lg-inline small">{{ auth()->user()->name }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow" style="min-width:230px" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
                    <li class="px-3 py-2">
                        <div class="fw-semibold">{{ auth()->user()->name }}</div>
                        <div class="small text-muted">{{ '@' . auth()->user()->username }}</div>
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    @if (! auth()->user()->must_change_password)
                        <li><a class="dropdown-item" href="{{ route('account.index') }}">Account settings</a></li>
                    @endif
                    <li><button type="button" class="dropdown-item" data-theme-toggle>Switch mode</button></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="dropdown-item text-danger">Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
            @endauth
        </div>
    </div>
</nav>

<main class="container pb-5">
    @if (session('cash_status'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('cash_status') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @includeWhen(auth()->check() && request()->routeIs('dashboard', 'pos.index', 'exchange.*'), 'partials.event-banner')
    @yield('content')
</main>

@auth
<div class="modal fade" id="scanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="scanTitle">Scan QR code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="scanLive" style="width:100%"></div>
                <div id="scanTmp" class="d-none"></div>
                <div id="scanErr" class="text-danger small mt-2"></div>
            </div>
        </div>
    </div>
</div>
@endauth

<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body pt-4 text-center">
                <h5 class="mb-2" id="cfmTitle">Please confirm</h5>
                <div class="text-muted" id="cfmText"></div>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-0 pb-4">
                <button type="button" class="btn btn-outline-secondary px-4" id="cfmCancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger px-4" id="cfmOk">Yes</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function () {
    const box = document.getElementById('confirmModal');
    const modal = bootstrap.Modal.getOrCreateInstance(box);
    const title = document.getElementById('cfmTitle');
    const text = document.getElementById('cfmText');
    const ok = document.getElementById('cfmOk');
    const cancel = document.getElementById('cfmCancel');
    let action = null;

    function open(message, o) {
        title.textContent = o.title || 'Please confirm';
        text.textContent = message;
        ok.textContent = o.ok || 'Yes';
        ok.className = 'btn px-4 ' + (o.btnClass || 'btn-danger');
        cancel.classList.toggle('d-none', !!o.noCancel);
        modal.show();
    }

    window.appConfirm = function (message, onOk, o) {
        action = onOk || null;
        open(message, o || {});
    };

    window.appAlert = function (message, heading) {
        action = null;
        open(message, { title: heading || 'Notice', ok: 'OK', btnClass: 'btn-dark', noCancel: true });
    };

    ok.addEventListener('click', function () {
        const run = action;
        action = null;
        modal.hide();
        if (run) run();
    });

    document.addEventListener('submit', function (e) {
        const f = e.target;
        const msg = f.dataset ? f.dataset.confirm : null;
        if (!msg) return;
        e.preventDefault();
        window.appConfirm(msg, function () { f.submit(); }, {
            ok: f.dataset.confirmOk,
            btnClass: f.dataset.confirmClass,
        });
    }, true);
})();
</script>

@auth
<script>
(function () {
    const root = document.documentElement;
    const buttons = document.querySelectorAll('[data-theme-toggle]');
    const KEY = 'invenpos_theme_{{ auth()->id() }}';

    function current() { return root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light'; }
    function label() {
        const dark = current() === 'dark';
        buttons.forEach(b => { b.textContent = dark ? 'Switch to light mode' : 'Switch to dark mode'; });
        document.querySelectorAll('.dropdown-menu[data-bs-theme]').forEach(m => m.setAttribute('data-bs-theme', current()));
    }
    function apply(t) { root.setAttribute('data-bs-theme', t); label(); }
    function remember(t) { try { localStorage.setItem(KEY, t); } catch (e) {} }

    buttons.forEach(b => b.addEventListener('click', function () {
        const next = current() === 'dark' ? 'light' : 'dark';
        apply(next);
        remember(next);
        fetch('{{ route('account.theme') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: JSON.stringify({ theme: next }),
        }).catch(function () {});
    }));

    window.addEventListener('storage', function (e) {
        if (e.key === KEY && (e.newValue === 'dark' || e.newValue === 'light')) apply(e.newValue);
    });
    function check() {
        try {
            const t = localStorage.getItem(KEY);
            if ((t === 'dark' || t === 'light') && t !== current()) apply(t);
        } catch (e) {}
    }
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
    window.addEventListener('focus', check);
    window.addEventListener('pageshow', check);
    try { if (!localStorage.getItem(KEY)) remember(current()); } catch (e) {}
    label();
})();
</script>
@endauth

@auth
<script src="{{ asset('js/invenscan.js') }}?v={{ $scanVersion }}"></script>
@endauth

@if ($showBell)
    @include('partials.cash-modals')
@endif

@if ($showBell)
<script>
(function () {
    const URL_LIST = '{{ route('notifications.index') }}';
    const URL_SEEN = '{{ route('notifications.seen') }}';
    const CSRF = '{{ csrf_token() }}';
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
        try {
            const res = await fetch(URL_LIST, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            data = await res.json();
            setBadge(data.unread);
            render();
        } catch (e) {}
    }

    wrap.addEventListener('show.bs.dropdown', async () => {
        render(); 
        try {
            await fetch(URL_SEEN, { method: 'POST', headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
            setBadge(0);
        } catch (e) {}
    });
    wrap.addEventListener('hidden.bs.dropdown', load);

    load();
    setInterval(() => { if (!document.hidden) load(); }, 15000);
})();
</script>
@endif

@auth
    @include('partials.idle-logout')
@endauth

{{-- SESSION TIMEOUT & FETCH INTERCEPTOR --}}
<script>
    // --- 1. FETCH INTERCEPTOR (For AJAX / POS requests) ---
    const originalFetch = window.fetch;
    window.fetch = async function(...args) {
        const response = await originalFetch.apply(this, args);
        if (response.status === 419 || response.status === 401) {
            window.location.href = "{{ route('login') }}";
            return new Promise(() => {}); 
        }
        return response;
    };

    // --- 2. IDLE TIMER (For inactivity) ---
    @auth
        // Get Laravel's session lifetime (in minutes) and convert to milliseconds
        const sessionLifetime = {{ config('session.lifetime', 120) }} * 60 * 1000;
        let idleTimer;

        function resetIdleTimer() {
            clearTimeout(idleTimer);
            
            // When the timer runs out, send a POST request to logout
            // This guarantees the server destroys the session, even if the bell is pinging.
            idleTimer = setTimeout(() => {
                // Create a hidden form to submit a POST request to the logout route
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = "{{ route('logout') }}";
                
                const csrfToken = document.createElement('input');
                csrfToken.type = 'hidden';
                csrfToken.name = '_token';
                csrfToken.value = "{{ csrf_token() }}";
                
                form.appendChild(csrfToken);
                document.body.appendChild(form);
                form.submit();
            }, sessionLifetime);
        }

        // Reset the timer every time the user moves the mouse, types, or taps the screen
        window.addEventListener('mousemove', resetIdleTimer);
        window.addEventListener('keydown', resetIdleTimer);
        window.addEventListener('click', resetIdleTimer);
        window.addEventListener('scroll', resetIdleTimer);
        window.addEventListener('touchstart', resetIdleTimer);

        // Start the timer as soon as the page loads
        resetIdleTimer();
    @endauth
</script>
</body>
</html>