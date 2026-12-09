(() => {
    const modal = document.getElementById('addPaymentType');
    if (!modal) return;
    modal.addEventListener('submit', event => {
        const message = event.target.dataset.paymentTypeConfirm;
        if (message && !window.confirm(message)) event.preventDefault();
    });
    if (modal.dataset.reopen === 'true') {
        window.addEventListener('load', () => bootstrap.Modal.getOrCreateInstance(modal).show());
    }
})();
