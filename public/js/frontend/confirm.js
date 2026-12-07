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
        cancel.textContent = o.cancel || 'Cancel';
        cancel.className = 'btn btn-outline-secondary px-4';
        cancel.onclick = typeof o.onCancel === 'function' ? o.onCancel : null;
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
        window.appConfirm(msg, function () { if (window.UnsavedChanges) window.UnsavedChanges.commitForm(f); else f.submit(); }, {
            ok: f.dataset.confirmOk,
            btnClass: f.dataset.confirmClass,
        });
    }, true);
})();
