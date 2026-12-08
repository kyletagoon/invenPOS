const bridge = window.POSReceiptBridge;
const confirmed = document.getElementById('receiptManuallyVerified');
if (bridge && confirmed) {
    const $ = id => document.getElementById(id);
    function render() {
        const electronic = bridge.method() !== 'cash';
        const amount = Number($('payAmount').value);
        $('receiptReviewAmount').textContent = amount > 0
            ? '₱' + amount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})
            : 'Not entered';
        confirmed.disabled = !electronic;
        const blocked = bridge.pending() || (electronic && !confirmed.checked);
        $('proceed').disabled = blocked;
        $('splitBtn').disabled = bridge.pending() || !bridge.method();
    }
    function invalidate() { confirmed.checked = false; render(); }
    ['payRef', 'payAmount', 'payOther'].forEach(id => $(id).addEventListener('input', invalidate));
    confirmed.addEventListener('change', render);
    window.PaymentReceipt = {
        reset: invalidate, render, invalidate,
        details: () => bridge.method() === 'cash' ? {} : {verified: confirmed.checked},
        validate: () => confirmed.checked ? null : 'Check the received funds in the store account and confirm the amount and reference.',
    };
    render();
}
