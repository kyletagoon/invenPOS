document.querySelector('.sc-exchange-payment-link')?.addEventListener('click', () => {
    const payment = document.getElementById('exchangePayment');
    if (!payment || payment.classList.contains('d-none')) return;
    payment.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    document.getElementById('exchangePaymentMethod')?.focus({ preventScroll: true });
});
