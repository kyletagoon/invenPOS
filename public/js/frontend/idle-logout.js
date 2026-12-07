const frontend_idle_logout = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    const LIMIT = frontend_idle_logout.idleMinutes * 60 * 1000;      // idle time before logout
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
