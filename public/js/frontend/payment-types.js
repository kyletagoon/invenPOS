(() => {
    const modal = document.getElementById('addPaymentType');
    if (!modal) return;
    if (modal.dataset.reopen === 'true') {
        window.addEventListener('load', () => bootstrap.Modal.getOrCreateInstance(modal).show());
    }
})();
