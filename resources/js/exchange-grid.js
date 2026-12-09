const dataNode = document.getElementById('exchangeGridData');
if (dataNode) {
    const data = JSON.parse(dataNode.textContent), $ = id => document.getElementById(id);
    const form = $('exchangeForm'), sections = [...form.querySelectorAll('.exchange-line')];
    const products = new Map(data.products.map(product => [String(product.id), product]));
    const categories = new Map(data.categories.map(category => [String(category.id), category]));
    let submitting = false, visibleLimit = 60, lastDue = null;
    const rows = () => [...$('replacementCart').querySelectorAll('.replacement-row')];
    const productOf = row => products.get(row.querySelector('.replacement-product').value);
    const quantityOf = row => Number(row.querySelector('.replacement-qty').value);
    const money = value => '₱' + Number(value).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const cents = value => Math.round(Number(value) * 100);
    function element(tag, className, text) {
        const node = document.createElement(tag); node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }
    const thumbnailPlaceholder = () => element('span', 'exchange-thumbnail-placeholder', 'No image');
    function handleThumbnailError(image) {
        const fallback = () => image.replaceWith(thumbnailPlaceholder());
        image.addEventListener('error', fallback, {once: true});
        if (image.complete && image.naturalWidth === 0) fallback();
    }
    document.querySelectorAll('[data-return-thumbnail] img').forEach(handleThumbnailError);
    function fillThumbnail(container, product) {
        if (!product?.image) { container.append(thumbnailPlaceholder()); return; }
        const image = element('img', '');
        image.alt = product.name; image.loading = 'lazy'; image.decoding = 'async';
        image.addEventListener('error', () => image.replaceWith(thumbnailPlaceholder()), {once: true});
        image.src = product.image; container.append(image);
    }
    function basket() {
        let valid = true, credit = 0, count = 0, replacement = 0;
        const stock = {}, originals = new Set();
        sections.forEach(section => {
            const input = section.querySelector('.return-qty'), qty = Number(input.value);
            section.querySelector('.select-return').checked = Number.isInteger(qty) && qty > 0;
            if (!input.checkValidity()) valid = false;
            let amount = 0;
            if (Number.isInteger(qty) && qty > 0) {
                const value = Number(section.dataset.credit), previous = Number(section.dataset.previous), total = Number(section.dataset.originalQty);
                amount = Math.round(value * (previous + qty) / total) - Math.round(value * previous / total);
                credit += amount; count += qty; originals.add(section.dataset.product);
            }
            section.querySelector('.line-status').textContent = qty > 0 ? `${qty} returned · ${money(amount / 100)} credit` : 'Not selected for exchange.';
        });
        rows().forEach(row => {
            const product = productOf(row), qty = quantityOf(row), input = row.querySelector('.replacement-qty');
            if (!product || !Number.isInteger(qty) || qty < 1 || qty > product.stock) valid = false;
            if (product && Number.isInteger(qty) && qty > 0) {
                stock[product.id] = (stock[product.id] || 0) + qty;
                replacement += cents(product.price) * qty;
            }
            input.max = product?.stock || 0;
        });
        if (Object.entries(stock).some(([id, qty]) => qty > products.get(id).stock)) valid = false;
        return {valid, credit, count, replacement, stock, originals, due: Math.max(0, replacement - credit)};
    }
    function renderCategories() {
        $('replacementCategory').replaceChildren(new Option('All categories', ''));
        const included = new Set([...products.values()].map(product => String(product.category)));
        categories.forEach((category, id) => { if (included.has(id)) $('replacementCategory').add(new Option(category.category_name, id)); });
        if ([...products.values()].some(product => !product.category)) $('replacementCategory').add(new Option('Uncategorized', 'uncategorized'));
    }
    function renderGrid(state = basket()) {
        const query = $('replacementSearch').value.trim().toLocaleLowerCase(), category = $('replacementCategory').value;
        const filtered = [...products.values()].filter(product => (!category || (category === 'uncategorized' ? !product.category : String(product.category) === category))
            && `${product.name} ${product.sku || ''} ${product.barcode || ''}`.toLocaleLowerCase().includes(query));
        const focused = document.activeElement?.dataset.product;
        const grid = $('replacementGrid'); grid.replaceChildren();
        filtered.slice(0, visibleLimit).forEach(product => {
            const available = Math.max(0, product.stock - (state.stock[product.id] || 0));
            const column = element('div', 'col-6 col-md-4'), button = element('button', 'card exchange-product h-100 w-100 text-start p-0');
            button.type = 'button'; button.dataset.product = product.id;
            button.setAttribute('aria-label', `Select ${product.name} as replacement`);
            button.disabled = state.count < 1 || available < 1;
            button.title = state.count < 1 ? 'Set return quantities first.' : available < 1 ? 'All available stock is selected.' : `Add one ${product.name}`;
            const placeholder = () => element('div', 'product-photo d-flex align-items-center justify-content-center text-muted fs-1', '▧');
            if (product.image) {
                const image = element('img', 'product-photo'); image.src = product.image; image.alt = product.name; image.loading = 'lazy';
                image.addEventListener('error', () => image.replaceWith(placeholder()), {once: true}); button.append(image);
            } else button.append(placeholder());
            const body = element('div', 'p-2 w-100');
            body.append(element('div', 'fw-semibold small exchange-product-name', product.name), element('div', 'small text-muted', product.sku),
                element('div', 'fw-bold mt-1', money(product.price)), element('div', 'small text-muted', `${available} available · ${product.stock} in stock`));
            if (state.originals.has(String(product.id))) body.append(element('span', 'badge text-bg-primary mt-1', 'Same item · current price'));
            button.append(body); button.addEventListener('click', () => choose(product)); column.append(button); grid.append(column);
        });
        $('replacementCount').textContent = `${filtered.length} item${filtered.length === 1 ? '' : 's'}${filtered.length > visibleLimit ? ` · showing ${visibleLimit}` : ''}`;
        $('replacementEmpty').classList.toggle('d-none', filtered.length > 0);
        $('moreReplacements').classList.toggle('d-none', filtered.length <= visibleLimit);
        $('replacementContext').textContent = state.count ? `${state.count} returned item(s) · ${money(state.credit / 100)} credit. Build a basket worth at least this amount.` : 'Set return quantities in Items being returned before choosing replacements.';
        $('scanReplacement').disabled = state.count < 1;
        if (focused) [...grid.querySelectorAll('button')].find(button => button.dataset.product === focused && !button.disabled)?.focus({preventScroll: true});
    }
    function addRow(productId, qty) {
        const existing = rows().find(row => row.querySelector('.replacement-product').value === String(productId));
        if (existing) { existing.querySelector('.replacement-qty').value = quantityOf(existing) + Number(qty); return; }
        const row = $('replacementRowTemplate').content.firstElementChild.cloneNode(true), product = products.get(String(productId));
        row.querySelector('.replacement-product').value = productId;
        row.querySelector('.replacement-qty').value = qty;
        row.querySelector('.replacement-name').textContent = product?.name || 'Unavailable replacement — remove this item';
        row.querySelector('.replacement-sku').textContent = product ? `${product.sku || ''} · ${money(product.price)} each` : '';
        fillThumbnail(row.querySelector('.replacement-thumbnail'), product);
        $('replacementCart').append(row);
    }
    function note(message, error = false) {
        $('replacementNote').textContent = message; $('replacementNote').className = `small mb-2 ${error ? 'text-danger' : 'text-success'}`;
    }
    function choose(product) {
        const state = basket();
        if (!state.count) return;
        if ((state.stock[product.id] || 0) >= product.stock) { note('No stock remains for this item in the current exchange.', true); return; }
        addRow(product.id, 1); note(`Added ${product.name} to the replacement basket.`); update();
    }
    function payment(state) {
        const needed = state.count > 0 && state.replacement >= state.credit && state.due > 0;
        const method = $('exchangePaymentMethod').value, electronic = method !== 'cash';
        $('exchangePayment').classList.toggle('d-none', !needed);
        $('exchangeExact').classList.toggle('d-none', electronic);
        $('exchangeExact').disabled = !needed;
        $('exchangeReferenceBox').classList.toggle('d-none', !electronic);
        $('exchangeOtherBox').classList.toggle('d-none', method !== 'other');
        $('exchangePayment').querySelectorAll('input,select').forEach(input => { input.disabled = !needed; });
        $('exchangeReference').disabled = !needed || !electronic;
        const digitsOnly = ['gcash', 'maya', 'other'].includes(method);
        $('exchangeReference').inputMode = digitsOnly ? 'numeric' : 'text';
        $('exchangeReference').placeholder = digitsOnly ? 'Full reference (digits only)' : '';
        $('exchangeVerified').disabled = !needed || !electronic;
        $('exchangeOtherType').disabled = !needed || method !== 'other';
        if (lastDue !== null && state.due !== lastDue) {
            $('exchangePaymentAmount').value = electronic && needed ? (state.due / 100).toFixed(2) : ''; $('exchangeVerified').checked = false;
        } else if (lastDue === null && !$('exchangePaymentAmount').value && electronic && needed) $('exchangePaymentAmount').value = (state.due / 100).toFixed(2);
        lastDue = state.due;
        const received = cents($('exchangePaymentAmount').value || 0);
        $('exchangeChange').textContent = money(!electronic && needed ? Math.max(0, received - state.due) / 100 : 0);
        let error = '';
        if (needed) {
            if (!method) error = 'No payment methods are available. Ask an administrator to add one.';
            else if (!$('exchangePaymentAmount').checkValidity() || received < state.due) error = 'Enter enough payment to cover the top-up.';
            else if (electronic && received !== state.due) error = 'Electronic payments must match the top-up exactly.';
            else if (method === 'other' && !$('exchangeOtherType').value.trim()) error = 'Enter the payment type.';
            else if (method === 'other' && ![...$('savedPaymentTypes').querySelectorAll('option')].some(option => option.value.toLowerCase() === $('exchangeOtherType').value.trim().toLowerCase())) error = 'Choose an available payment type.';
            else if (digitsOnly && !/^[0-9]{6,40}$/.test($('exchangeReference').value)) error = 'Enter the full payment reference using 6–40 digits only.';
            else if (electronic && !/^[A-Za-z0-9][A-Za-z0-9._\/-]{5,39}$/.test($('exchangeReference').value.replace(/\s+/g, ''))) error = 'Enter the full payment reference (6–40 characters).';
            else if (electronic && !$('exchangeVerified').checked) error = 'Confirm received funds in the store account.';
        }
        $('exchangePaymentError').textContent = error;
        return !error;
    }
    function update() {
        const state = basket(), review = $('exchangeReview'); review.replaceChildren();
        sections.forEach(section => {
            const qty = Number(section.querySelector('.return-qty').value);
            if (qty > 0) review.append(element('li', '', `Return: ${section.dataset.name} × ${qty}`));
        });
        rows().forEach((row, index) => {
            row.querySelectorAll('[data-field]').forEach(field => { field.name = `items[${index}][${field.dataset.field}]`; });
            const product = productOf(row), qty = quantityOf(row);
            if (product) review.append(element('li', '', `Replacement: ${product.name} (${product.sku || ''}) × ${qty} · ${money(product.price * qty)}`));
        });
        const all = sections.every(section => Number(section.querySelector('.return-qty').value) === Number(section.querySelector('.return-qty').max));
        $('exchangeAll').checked = all;
        $('exchangeAll').indeterminate = !all && state.count > 0;
        $('replacementCartEmpty').classList.toggle('d-none', rows().length > 0);
        $('returnCredit').textContent = money(state.credit / 100);
        $('replacementValue').textContent = money(state.replacement / 100);
        $('topUpAmount').textContent = money(state.due / 100);
        const complete = state.valid && state.count > 0 && rows().length > 0 && state.replacement >= state.credit;
        $('exchangeStatus').textContent = !state.valid ? 'Check return quantities, replacement quantities and stock.' : state.replacement < state.credit
            ? `Add ${money((state.credit - state.replacement) / 100)} more in replacement value. Refunds and unused credit are not allowed.`
            : complete ? (state.due ? `Collect ${money(state.due / 100)} to complete this exchange.` : 'Same-value exchange. No additional payment.') : 'Choose returned items and a replacement basket.';
        $('submitBtn').disabled = !complete || !payment(state) || submitting;
        // Payment controls still need updating while a basket is incomplete.
        if (!complete) payment(state);
        renderGrid(state);
    }
    Object.values(data.previous).forEach(item => addRow(item.product_id, item.quantity));
    $('replacementSearch').addEventListener('input', () => { visibleLimit = 60; renderGrid(); });
    $('replacementCategory').addEventListener('change', () => { visibleLimit = 60; renderGrid(); });
    $('moreReplacements').addEventListener('click', () => { visibleLimit += 60; renderGrid(); });
    $('replacementSearch').addEventListener('keydown', event => {
        if (event.key !== 'Enter') return; event.preventDefault();
        const value = event.target.value.trim().toLocaleLowerCase();
        const product = [...products.values()].find(product => [product.sku, product.barcode].some(code => code && code.toLocaleLowerCase() === value));
        if (product) choose(product); else note('Choose a card or enter an exact SKU.', true);
    });
    $('scanReplacement').addEventListener('click', () => window.InvenScan.open('Scan replacement item', code => {
        const value = String(code).trim().toLocaleLowerCase();
        const product = [...products.values()].find(product => [product.sku, product.barcode].some(code => code && code.toLocaleLowerCase() === value));
        if (product) choose(product); else note('This item is unavailable for exchange.', true);
    }));
    form.addEventListener('input', event => {
        if (event.target.matches('.return-qty, .replacement-qty, #reason')) { if (event.target.id !== 'reason') update(); }
        if (event.target.closest('#exchangePayment')) { $('exchangeVerified').checked = event.target.id === 'exchangeVerified' && event.target.checked; update(); }
    });
    form.addEventListener('change', event => {
        if (event.target.id === 'exchangeAll') {
            sections.forEach(section => { const input = section.querySelector('.return-qty'); input.value = event.target.checked ? input.max : ''; });
            update();
        }
        if (event.target.matches('.select-return')) {
            const input = event.target.closest('.exchange-line').querySelector('.return-qty');
            input.value = event.target.checked ? (Number(input.value) > 0 ? input.value : '1') : '';
            update();
        }
        if (event.target.matches('.exchange-line select')) { update(); }
        if (event.target.id === 'exchangePaymentMethod') {
            $('exchangePaymentAmount').value = event.target.value === 'cash' ? '' : (basket().due / 100).toFixed(2);
            $('exchangeVerified').checked = false; $('exchangeReference').value = ''; $('exchangeOtherType').value = ''; update();
        }
    });
    $('exchangeExact').addEventListener('click', () => {
        $('exchangePaymentAmount').value = (basket().due / 100).toFixed(2); update();
    });
    form.addEventListener('focusin', event => { if (event.target.matches('.return-qty, .replacement-qty')) event.target.select(); });
    form.addEventListener('click', event => { if (event.target.closest('.remove-replacement')) { event.target.closest('.replacement-row').remove(); update(); } });
    form.addEventListener('review:prepare', event => { update(); if ($('submitBtn').disabled) event.preventDefault(); });
    form.addEventListener('submit', event => { update(); if ($('submitBtn').disabled) { event.preventDefault(); return; } submitting = true; $('submitBtn').disabled = true; });
    function registerExchangeWarning() {
        window.UnsavedChanges.register('exchange', {
            form, label: 'current exchange',
            isDirty: () => !submitting && (rows().length > 0 || $('reason').value.trim() !== '' || sections.some(section => Number(section.querySelector('.return-qty').value) > 0 || section.querySelector('select').value !== 'good')),
            message: 'Your exchange has not been completed. Leaving will discard its return selections, replacement basket and payment details.',
        });
    }
    if (window.UnsavedChanges) registerExchangeWarning();
    else window.addEventListener('unsaved-ready', registerExchangeWarning, {once: true});
    renderCategories(); update();
}
