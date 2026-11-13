@php $idleMinutes = max(1, (int) config('session.lifetime', 10)); @endphp

<form id="idleLogoutForm" method="POST" action="{{ route('logout') }}" class="d-none">@csrf<input type="hidden" name="session_expired" value="1"></form>

<div class="modal fade" id="idleModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true" style="z-index:2000">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center pt-4">
                <h5 class="mb-2">Still there?</h5>
                <div>You will be logged out in <strong id="idleLeft">60</strong> seconds.</div>
                <div class="small text-muted mt-2">Anything not saved, like a sale in progress, will be lost.</div>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-0 pb-4">
                <button type="button" class="btn btn-outline-secondary px-3" id="idleOut">Log out now</button>
                <button type="button" class="btn btn-dark px-3" id="idleStay">Stay logged in</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const LIMIT = {{ $idleMinutes }} * 60 * 1000;      // idle time before logout
    const WARN  = Math.min(60 * 1000, LIMIT / 2);        // warning window
    const KEY   = 'invenpos_last_active';

    const box = document.getElementById('idleModal');
    const left = document.getElementById('idleLeft');
    const modal = bootstrap.Modal.getOrCreateInstance(box);
    let last = Date.now();
    let warning = false;

    function save() { try { localStorage.setItem(KEY, String(last)); } catch (e) {} }

    function mark() {
        if (warning) return;                 // only the buttons can dismiss the warning
        const now = Date.now();
        if (now - last < 1000) return;       // do not work on every mouse move
        last = now;
        save();
    }

    ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll', 'click']
        .forEach(ev => window.addEventListener(ev, mark, { passive: true }));

    function logout() { window.invenSessionExpired = true; document.getElementById('idleLogoutForm').submit(); }

    function stay() {
        last = Date.now();
        save();
        warning = false;
        modal.hide();
    }

    document.getElementById('idleStay').addEventListener('click', stay);
    document.getElementById('idleOut').addEventListener('click', logout);

    function tick() {
        let latest = last;
        try {
            const other = parseInt(localStorage.getItem(KEY), 10);   // activity in another tab
            if (other > latest) latest = other;
        } catch (e) {}

        const idle = Date.now() - latest;

        if (idle >= LIMIT) { logout(); return; }

        if (idle >= LIMIT - WARN) {
            left.textContent = Math.max(1, Math.ceil((LIMIT - idle) / 1000));
            if (!warning) { warning = true; modal.show(); }
        } else if (warning) {
            warning = false;
            modal.hide();
        }
    }

    save();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
})();
</script>