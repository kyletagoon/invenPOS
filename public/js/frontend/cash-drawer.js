const frontend_cash_drawer = JSON.parse(document.currentScript.previousElementSibling.textContent);

(function () {
    const opening = document.getElementById('openingModal');
    if (opening) {
        opening.addEventListener('shown.bs.modal', () => {
            const i = document.getElementById('openingAmount');
            i.focus(); i.select();
        });
        new bootstrap.Modal(opening, { backdrop: 'static', keyboard: false }).show();
    }

    const remit = document.getElementById('remitModal');
    remit.addEventListener('shown.bs.modal', () => document.getElementById('remitAmount').focus());
    if (frontend_cash_drawer.showRemitErrors) {
        new bootstrap.Modal(remit).show();
    }
})();
