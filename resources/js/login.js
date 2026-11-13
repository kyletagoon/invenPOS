const form = document.getElementById('loginForm');
if (form) {
    const button = form.querySelector('button[type=submit]'), error = document.getElementById('loginConnectionError');
    const label = button.textContent;
    let pending = false;
    function reset() { pending = false; button.disabled = false; button.textContent = label; form.removeAttribute('aria-busy'); }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending) return;
        pending = true; button.disabled = true; button.textContent = 'Logging in…'; form.setAttribute('aria-busy', 'true');
        error.classList.add('hidden'); error.textContent = '';
        const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 15000);
        try {
            // Refresh the cookie/token pair before sending credentials. Never
            // persist the password or bypass the server's CSRF validation.
            const response = await fetch(form.dataset.sessionUrl, {
                credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}, signal: controller.signal,
            });
            if (!response.ok) throw new Error('Session refresh failed');
            const data = await response.json();
            if (typeof data.token !== 'string' || !data.token) throw new Error('Session token missing');
            if (data.authenticated) { window.location.assign(data.redirect); return; }
            form.querySelector('[name=_token]').value = data.token;
            HTMLFormElement.prototype.submit.call(form);
        } catch (_) {
            error.textContent = 'Could not sign in right now. Check your connection and try again.';
            error.classList.remove('hidden'); reset();
        } finally { clearTimeout(timeout); }
    });
    window.addEventListener('pageshow', event => { if (event.persisted) reset(); });
}
