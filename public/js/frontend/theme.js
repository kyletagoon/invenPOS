const frontend_theme = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    // Load the shared controls only after their styles are available.
    const scriptUrl = document.currentScript.src;
    const controlsStyle = document.createElement('link');
    controlsStyle.rel = 'stylesheet';
    controlsStyle.href = new URL('../../css/frontend/controls.css', scriptUrl).href;
    controlsStyle.addEventListener('load', () => {
        const controlsScript = document.createElement('script');
        controlsScript.src = new URL('./controls.js', scriptUrl).href;
        document.head.appendChild(controlsScript);
    }, {once: true});
    document.head.appendChild(controlsStyle);

    const root = document.documentElement;
    const buttons = document.querySelectorAll('[data-theme-toggle]');
    const KEY = frontend_theme.storageKey;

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
        fetch(frontend_theme.themeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': frontend_theme.csrf },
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
