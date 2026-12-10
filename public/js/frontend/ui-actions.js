/* Declarative view actions. Blade provides data; behavior stays in JavaScript. */
document.addEventListener('click', event => {
    const button = event.target.closest('[data-action]');
    if (!button) return;
    const data = button.dataset;
    switch (data.action) {
        case 'scan-restock': scanToRestock(); break;
        case 'product-view': setView(data.view); break;
        case 'restock': openRestockModal(Number(data.productId), data.productName, Number(data.quantity), Number(data.reorder)); break;
        case 'product-label': openLabelModal(Number(data.productId)); break;
        case 'print-label': printLabel(); break;
        case 'print': window.print(); break;
        case 'print-silently': printSilently(data.url); break;
        case 'void-sale': openVoidModal(Number(data.saleId), data.receipt); break;
        case 'category-add': openCat('add', data.url, ''); break;
        case 'category-edit': openCat('edit', data.url, data.name); break;
        case 'category-archive': openArchive(data.url, data.name); break;
        case 'scan-product': scanProduct(); break;
        case 'copy-pin': copyPin(); break;
    }
});

document.addEventListener('change', event => {
    const input = event.target;
    switch (input.dataset.change) {
        case 'submit': input.form.requestSubmit(); break;
        case 'report-period':
            document.getElementById('fromDate').value = '';
            document.getElementById('toDate').value = '';
            input.form.requestSubmit();
            break;
        case 'receipt-period-manual':
            ['rcFrom', 'rcTo'].forEach(id => {
                const field = document.getElementById(id);
                field.value = '';
                field.dispatchEvent(new Event('change', {bubbles: true}));
            });
            break;
        case 'receipt-period':
            document.getElementById('rcFrom').value = '';
            document.getElementById('rcTo').value = '';
            input.form.requestSubmit();
            break;
        case 'label-preview': updateLabelPreview(); break;
        case 'product-mode': toggleProductMode(); break;
        case 'damage-reason': toggleCustomReason(); break;
        case 'password-visibility':
            ['pw', 'pw2'].forEach(id => { document.getElementById(id).type = input.checked ? 'text' : 'password'; });
            break;
    }
});

document.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('[data-submit-enter]')) {
        event.preventDefault();
        event.target.form.requestSubmit();
    }
});
