const dataNode = document.getElementById('exchangeGridData');
if (dataNode) {
    const data = JSON.parse(dataNode.textContent);
    const $ = id => document.getElementById(id);
    const form = $('exchangeForm');
    const sections = [...form.querySelectorAll('.exchange-line')];
    const products = new Map(data.products.map(product => [String(product.id), product]));
    const categories = new Map(data.categories.map(category => [String(category.id), category]));
    let active = sections[0], dirty = false, submitting = false, visibleLimit = 60;
    const returned = section => Number(section.querySelector('.return-qty').value);
    const rows = section => [...section.querySelectorAll('.replacement-row')];
    const productOf = row => products.get(row.querySelector('.replacement-product').value);
    const quantityOf = row => Number(row.querySelector('.replacement-qty').value);
    const allocated = section => rows(section).reduce((sum, row) => sum + (Number.isInteger(quantityOf(row)) && quantityOf(row) > 0 ? quantityOf(row) : 0), 0);
    const eligible = (product, section) => String(product.id) === section.dataset.product || Math.round(product.price * 100) === Number(section.dataset.paid);
    const money = value => '₱' + Number(value).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    function categoryAncestors(id) {
        const result = [];
        id = id == null ? '' : String(id);
        while (categories.has(id) && !result.includes(id)) {
            result.push(id); const parent = categories.get(id).parent_id;
            id = parent == null ? '' : String(parent);
        }
        return result;
    }
    const categoryLabel = id => categoryAncestors(id).reverse().map(key => categories.get(key).category_name).join(' / ');
    function reserved() {
        const counts = {};
        sections.filter(section => returned(section) > 0).forEach(section => rows(section).forEach(row => {
            const product = productOf(row), qty = quantityOf(row);
            if (product && Number.isInteger(qty) && qty > 0) counts[product.id] = (counts[product.id] || 0) + qty;
        }));
        return counts;
    }
    function renderCategories() {
        const select = $('replacementCategory');
        const old = select.value;
        const included = new Set([...products.values()].filter(product => eligible(product, active)).flatMap(product => categoryAncestors(product.category)));
        select.replaceChildren(new Option('All eligible categories', ''));
        categories.forEach((category, id) => { if (included.has(id)) select.add(new Option(categoryLabel(id), id)); });
        if ([...products.values()].some(product => eligible(product, active) && !product.category)) select.add(new Option('Uncategorized', 'uncategorized'));
        if ([...select.options].some(option => option.value === old)) select.value = old;
    }
    function element(tag, className, text) {
        const node = document.createElement(tag); node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }
    function renderGrid() {
        const query = $('replacementSearch').value.trim().toLocaleLowerCase();
        const category = $('replacementCategory').value;
        const stock = reserved();
        const remaining = returned(active) - allocated(active);
        const ready = active.querySelector('.return-qty').checkValidity() && Number.isInteger(returned(active)) && returned(active) > 0;
        const eligibleProducts = [...products.values()].filter(product => eligible(product, active));
        const filtered = eligibleProducts.filter(product => {
            const matchCategory = !category || (category === 'uncategorized' ? !product.category : categoryAncestors(product.category).includes(category));
            return matchCategory && `${product.name} ${product.sku || ''} ${product.barcode || ''}`.toLocaleLowerCase().includes(query);
        });
        const grid = $('replacementGrid');
        const focused = document.activeElement?.dataset.product;
        grid.replaceChildren();
        filtered.slice(0, visibleLimit).forEach(product => {
            const available = Math.max(0, product.stock - (stock[product.id] || 0));
            const column = element('div', 'col-6 col-md-4');
            const button = element('button', 'card exchange-product h-100 w-100 text-start p-0');
            button.type = 'button'; button.dataset.product = product.id;
            button.setAttribute('aria-label', `Select ${product.name} as replacement`);
            button.disabled = !ready || remaining <= 0 || available < 1;
            button.title = !ready ? 'Set the return quantity first.' : remaining <= 0 ? 'All returned units have replacements. Remove or reduce one to choose another.' : available < 1 ? 'All stock is already allocated in this exchange.' : `Add one ${product.name}`;
            const placeholder = () => element('div', 'product-photo d-flex align-items-center justify-content-center text-muted fs-1', '▧');
            if (product.image) {
                const image = element('img', 'product-photo'); image.src = product.image;
                image.alt = product.name; image.loading = 'lazy'; image.addEventListener('error', () => image.replaceWith(placeholder()), {once: true});
                button.append(image);
            } else button.append(placeholder());
            const body = element('div', 'p-2 w-100');
            body.append(element('div', 'fw-semibold small exchange-product-name', product.name), element('div', 'small text-muted', product.sku),
                element('div', 'fw-bold mt-1', money(product.price)), element('div', 'small text-muted', `${available} available · ${product.stock} in stock`));
            if (String(product.id) === active.dataset.product) body.append(element('span', 'badge text-bg-primary mt-1', 'Same item'));
            else body.append(element('span', 'badge text-bg-success mt-1', 'Same price'));
            button.append(body); button.addEventListener('click', () => choose(product));
            column.append(button); grid.append(column);
        });
        $('replacementCount').textContent = `${filtered.length} eligible item${filtered.length === 1 ? '' : 's'}${filtered.length > visibleLimit ? ` · showing ${visibleLimit}` : ''}`;
        $('replacementEmpty').classList.toggle('d-none', filtered.length > 0);
        $('replacementEmpty').textContent = eligibleProducts.length ? 'No eligible items match your search or category.' : 'No eligible in-stock replacements are currently available for this receipt item.';
        $('moreReplacements').classList.toggle('d-none', filtered.length <= visibleLimit);
        if (focused) [...grid.querySelectorAll('button')].find(button => button.dataset.product === focused && !button.disabled)?.focus({preventScroll: true});
        $('replacementContext').textContent = !ready ? `Set a return quantity for ${active.dataset.name} in Items being returned.`
            : remaining > 0 ? `${active.dataset.name}: choose ${remaining} more replacement${remaining === 1 ? '' : 's'}. Same item or ${money(Number(active.dataset.paid) / 100)} originally paid per unit.`
                : `${active.dataset.name}: all replacements are selected. Edit quantities or remove an item to change your selection.`;
        $('scanReplacement').disabled = !ready || remaining <= 0;
    }
    function addRow(section, productId, quantity = 1) {
        const row = $('replacementRowTemplate').content.firstElementChild.cloneNode(true);
        row.querySelector('[data-field=sale_item_id]').value = section.dataset.line;
        row.querySelector('.replacement-product').value = productId;
        row.querySelector('.replacement-qty').value = quantity;
        const product = products.get(String(productId));
        row.querySelector('.replacement-name').textContent = product?.name || 'Unavailable replacement — remove this item';
        row.querySelector('.replacement-sku').textContent = product ? `${product.sku || ''} · ${money(product.price)}${String(product.id) === section.dataset.product ? ' · Same item' : ''}` : '';
        section.querySelector('.replacements').append(row);
    }
    function choose(product) {
        const input = active.querySelector('.return-qty');
        if (!input.checkValidity() || returned(active) < 1 || !eligible(product, active)) return;
        if (allocated(active) >= returned(active)) { note('All returned units already have replacements. Remove or reduce one first.', true); return; }
        const stock = reserved();
        if ((stock[product.id] || 0) >= product.stock) { note('No stock remains for this item in the current exchange.', true); return; }
        const existing = rows(active).find(row => row.querySelector('.replacement-product').value === String(product.id));
        if (existing) existing.querySelector('.replacement-qty').value = Math.max(0, Number.isInteger(quantityOf(existing)) ? quantityOf(existing) : 0) + 1;
        else addRow(active, product.id);
        dirty = true; note(`Added ${product.name} for ${active.dataset.name}.`); update();
    }
    function note(message, error = false) {
        $('replacementNote').textContent = message;
        $('replacementNote').className = `small mb-2 ${error ? 'text-danger' : 'text-success'}`;
    }
    function activate(section, scroll = false) {
        if (section !== active) {
            active = section; visibleLimit = 60;
            $('activeReturnLine').value = section.dataset.line;
            $('replacementSearch').value = ''; $('replacementCategory').value = ''; note(''); renderCategories();
        }
        update();
        if (scroll) $('activeReturnLine').scrollIntoView({behavior: 'smooth', block: 'center'});
    }
    function update() {
        let valid = true, total = 0, index = 0;
        const stock = {}, review = $('exchangeReview'); review.replaceChildren();
        sections.forEach(section => {
            const input = section.querySelector('.return-qty'), count = returned(section);
            const selected = Number.isInteger(count) && count > 0;
            section.classList.toggle('active-return', section === active);
            let matched = 0, complete = true;
            rows(section).forEach(row => {
                const qtyInput = row.querySelector('.replacement-qty'), product = productOf(row), qty = quantityOf(row);
                row.querySelectorAll('[data-field]').forEach(field => { field.disabled = !selected; field.name = `items[${index}][${field.dataset.field}]`; }); index++;
                qtyInput.max = product?.stock || 0;
                const okay = product && eligible(product, section) && Number.isInteger(qty) && qty > 0 && qtyInput.checkValidity();
                row.classList.toggle('border-danger', selected && !okay);
                if (!selected) return;
                if (!okay) complete = false;
                if (Number.isInteger(qty) && qty > 0) matched += qty;
                if (product && Number.isInteger(qty) && qty > 0) {
                    stock[product.id] = (stock[product.id] || 0) + qty;
                    review.append(element('li', '', `${section.dataset.name} → ${product.name} (${product.sku || ''}) × ${qty}`));
                }
            });
            const okay = !selected || (complete && matched === count && input.checkValidity());
            const status = section.querySelector('.line-status');
            status.textContent = selected ? `${matched} replacement(s) selected for ${count} returned item(s).` : 'Not selected for exchange.';
            status.className = `small mt-2 line-status ${okay ? 'text-success' : 'text-danger'}`;
            if (!okay || !input.checkValidity()) valid = false;
            if (selected) total += count;
        });
        const insufficient = Object.entries(stock).some(([id, qty]) => qty > (products.get(id)?.stock || 0));
        valid = valid && total > 0 && !insufficient;
        $('exchangeStatus').textContent = insufficient ? 'Combined replacement quantities exceed available stock.' : valid ? `${total} item(s) ready. One-for-one exchange; no payment or refund.` : 'Match every selected return quantity with eligible replacements.';
        $('submitBtn').disabled = !valid || submitting;
        renderGrid();
    }
    sections.forEach(section => Object.values(data.previous).filter(item => String(item.sale_item_id) === section.dataset.line).forEach(item => addRow(section, item.product_id, item.quantity)));
    active = sections.find(section => returned(section) > 0) || active;
    $('activeReturnLine').value = active.dataset.line;
    $('activeReturnLine').addEventListener('change', event => activate(sections.find(section => section.dataset.line === event.target.value)));
    $('replacementSearch').addEventListener('input', () => { visibleLimit = 60; renderGrid(); });
    $('replacementSearch').addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const value = event.target.value.trim().toLocaleLowerCase();
        const product = [...products.values()].find(product => eligible(product, active) && [product.sku, product.barcode].some(code => code && code.toLocaleLowerCase() === value));
        if (product) choose(product);
        else note('Choose a replacement card, or enter an exact SKU to add an item.', true);
    });
    $('replacementCategory').addEventListener('change', () => { visibleLimit = 60; renderGrid(); });
    $('moreReplacements').addEventListener('click', () => { visibleLimit += 60; renderGrid(); });
    $('scanReplacement').addEventListener('click', () => {
        const scannedSection = active;
        window.InvenScan.open('Scan replacement item', code => {
            if (active !== scannedSection) return;
            const value = String(code).trim().toLocaleLowerCase();
            const product = [...products.values()].find(product => [product.sku, product.barcode].some(code => code && code.toLocaleLowerCase() === value));
            if (!product || !eligible(product, active)) { note('This item is not an eligible replacement for this receipt line.', true); return; }
            choose(product);
        });
    });
    form.addEventListener('focusin', event => {
        if (event.target.matches('.return-qty, .replacement-qty')) {
            activate(event.target.closest('.exchange-line')); event.target.select();
        }
    });
    form.addEventListener('input', event => {
        if (event.target.matches('.return-qty, .replacement-qty, #reason')) { dirty = true; update(); }
    });
    form.addEventListener('change', event => {
        if (event.target.matches('.exchange-line select')) { dirty = true; update(); }
    });
    form.addEventListener('click', event => {
        if (event.target.closest('.browse-replacements')) activate(event.target.closest('.exchange-line'), true);
        if (event.target.closest('.remove-replacement')) { event.target.closest('.replacement-row').remove(); dirty = true; update(); }
    });
    form.addEventListener('submit', event => {
        update();
        if ($('submitBtn').disabled) { event.preventDefault(); return; }
        submitting = true; $('submitBtn').disabled = true;
    });
    window.addEventListener('beforeunload', event => {
        if (dirty && !submitting && !window.invenSessionExpired) { event.preventDefault(); event.returnValue = ''; }
    });
    renderCategories(); update();
}
