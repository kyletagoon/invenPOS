const frontend_session = JSON.parse(document.currentScript.previousElementSibling.textContent);

    // --- 1. FETCH INTERCEPTOR (For AJAX / POS requests) ---
    const originalFetch = window.fetch;
    const loginDestination = new URL(frontend_session.loginUrl, window.location.href);
    window.fetch = async function(...args) {
        const response = await originalFetch.apply(this, args);
        const finalUrl = response.redirected && response.url ? new URL(response.url) : null;
        const redirectedToLogin = finalUrl && finalUrl.origin === loginDestination.origin && finalUrl.pathname === loginDestination.pathname;
        if (response.status === 419 || response.status === 401 || redirectedToLogin) {
            window.invenSessionExpired = true;
            window.location.replace(loginDestination.href);
            return new Promise(() => {});
        }
        return response;
    };
