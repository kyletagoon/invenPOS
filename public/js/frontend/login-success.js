(() => {
    const notice = document.getElementById('loginSuccess');
    if (!notice) return;
    const dismiss = () => notice.remove();
    notice.querySelector('.sc-login-success-close')?.addEventListener('click', dismiss);
    window.setTimeout(dismiss, 3200);
    window.addEventListener('pageshow', event => {
        if (event.persisted) dismiss();
    });
})();
