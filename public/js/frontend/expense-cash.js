(function () {
    const form = document.getElementById('adminExpenseForm');
    if (!form) return;
    const amount = document.getElementById('adminExpenseAmount');
    const save = document.getElementById('adminExpenseSave');
    const feedback = document.getElementById('adminExpenseCashFeedback');
    const date = form.elements.expense_date;
    const available = Number(form.dataset.cashCents);
    const money = cents => (cents / 100).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    function validate() {
        const raw = amount.value.trim();
        const cents = Math.round(Number(raw) * 100);
        const numeric = /^\d+(?:\.\d{1,2})?$/.test(raw) && Number.isSafeInteger(cents) && cents > 0;
        const exceeds = numeric && cents > available;
        amount.setCustomValidity(exceeds ? 'Insufficient cash on hand.' : raw && !numeric ? 'Enter a positive amount with up to two decimal places.' : '');
        save.disabled = !numeric || exceeds;
        feedback.classList.toggle('text-danger', exceeds || Boolean(raw && !numeric));
        feedback.classList.toggle('text-muted', !exceeds && !(raw && !numeric));
        if (exceeds) {
            feedback.textContent = 'Insufficient cash on hand. Exceeds available cash by ₱' + money(cents - available) + '.';
        } else if (raw && !numeric) {
            feedback.textContent = 'Enter a positive amount with up to two decimal places.';
        } else if (numeric && date.value === form.dataset.today) {
            feedback.textContent = 'Estimated remaining cash: ₱' + money(available - cents);
        } else if (date.value !== form.dataset.today) {
            feedback.textContent = 'Historical expense: the system also checks cash available on the selected date.';
        } else {
            feedback.textContent = '';
        }
    }
    amount.addEventListener('input', validate);
    date.addEventListener('change', validate);
    form.addEventListener('submit', event => {
        validate();
        if (save.disabled) event.preventDefault();
    });
    window.addEventListener('pageshow', validate);
    validate();
})();
