const dataNode = document.getElementById('eventSelectionData');
if (dataNode) {
    const data = JSON.parse(dataNode.textContent);
    const $ = id => document.getElementById(id);
    const categories = new Map(data.categories.map(c => [String(c.id), {...c, parent_id: c.parent_id == null ? null : String(c.parent_id)}]));
    const rows = [...document.querySelectorAll('.prod-row')];
    const chosenCategories = new Set(data.selectedCategories.map(String).filter(id => categories.has(id)));
    const scope = () => document.querySelector('[name=scope]:checked').value;
    function ancestors(id) {
        const ids = [];
        while (id && categories.has(id) && !ids.includes(id)) {
            ids.push(id); id = categories.get(id).parent_id;
        }
        return ids;
    }
    const label = id => ancestors(id).reverse().map(key => categories.get(key).name).join(' / ');
    const inside = (id, parent) => ancestors(id).includes(parent);
    const target = () => $('eventSubcategory').value || $('eventCategory').value;
    function removable(text, remove) {
        const span = document.createElement('span');
        span.className = 'badge text-bg-light border d-inline-flex align-items-center gap-2 text-wrap text-start';
        const name = document.createElement('span'); name.textContent = text;
        const button = document.createElement('button'); button.type = 'button'; button.className = 'btn-close';
        button.setAttribute('aria-label', `Remove ${text}`); button.addEventListener('click', remove);
        span.append(name, button); return span;
    }
    function renderCategories() {
        const box = $('eventCategorySelections'); box.replaceChildren();
        chosenCategories.forEach(id => {
            const chip = removable(label(id), () => { chosenCategories.delete(id); renderCategories(); });
            const input = document.createElement('input'); input.type = 'hidden'; input.name = 'categories[]'; input.value = id;
            input.disabled = scope() !== 'category_tree'; chip.append(input); box.append(chip);
        });
        $('eventCategoryEmpty').classList.toggle('d-none', chosenCategories.size > 0);
    }
    function renderSelectedProducts() {
        const selected = rows.filter(row => row.querySelector('input').checked);
        $('eventSelectedCount').textContent = `${selected.length} item${selected.length === 1 ? '' : 's'} selected`;
        const box = $('eventSelectedProducts'); box.replaceChildren();
        selected.forEach(row => box.append(removable(row.textContent.trim(), () => {
            row.querySelector('input').checked = false; renderSelectedProducts();
        })));
    }
    function filterProducts() {
        const parent = target(), query = $('prodSearch').value.trim().toLocaleLowerCase();
        let count = 0;
        rows.forEach(row => {
            const input = row.querySelector('input');
            input.disabled = scope() !== 'items';
            const belongs = parent === 'uncategorized' ? !row.dataset.category : inside(row.dataset.category, parent);
            const visible = scope() === 'items' && parent && belongs && row.dataset.name.toLocaleLowerCase().includes(query);
            row.classList.toggle('d-none', !visible); if (visible) count++;
        });
        $('prodSearch').disabled = !parent;
        $('selectVisibleProducts').disabled = count === 0;
        $('eventVisibleCount').textContent = `${count} item${count === 1 ? '' : 's'} shown`;
        $('eventProductsEmpty').classList.toggle('d-none', count > 0);
        $('eventProductsEmpty').textContent = parent ? 'No active items match this category and search.' : 'Choose a category to see its items.';
        $('addEventCategory').disabled = !parent || parent === 'uncategorized';
    }
    function subcategories(value = '') {
        const parent = $('eventCategory').value;
        const select = $('eventSubcategory'); select.replaceChildren(new Option('All subcategories and direct items', ''));
        categories.forEach((category, id) => {
            if (id !== parent && inside(id, parent)) select.add(new Option(label(id), id));
        });
        select.disabled = select.options.length === 1;
        if ([...select.options].some(option => option.value === value)) select.value = value;
        filterProducts();
    }
    function syncScope() {
        const mode = scope();
        $('eventFilters').classList.toggle('d-none', mode === 'all');
        $('catBox').classList.toggle('d-none', mode !== 'category_tree');
        $('prodBox').classList.toggle('d-none', mode !== 'items');
        const uncategorized = $('eventCategory').querySelector('[value=uncategorized]');
        uncategorized.hidden = mode !== 'items'; uncategorized.disabled = mode !== 'items';
        if (mode !== 'items' && $('eventCategory').value === 'uncategorized') { $('eventCategory').value = ''; subcategories(); }
        $('eventCategory').disabled = mode === 'all';
        $('eventScopeHelp').textContent = mode === 'items'
            ? 'Categories only filter the list. Only checked items receive the event price. Your selections stay checked when you browse another category.'
            : 'Choose a category or subcategory, then add it below. Every item in an added group, including its subcategories, receives the event price.';
        renderCategories(); filterProducts(); renderSelectedProducts();
    }
    const roots = data.categories.filter(c => c.parent_id == null || !categories.has(String(c.parent_id)));
    roots.forEach(c => $('eventCategory').add(new Option(c.name, String(c.id))));
    $('eventCategory').add(new Option('Uncategorized items', 'uncategorized'));
    if ([...$('eventCategory').options].some(o => o.value === String(data.filterCategory))) $('eventCategory').value = String(data.filterCategory);
    subcategories(String(data.filterSubcategory));
    document.querySelectorAll('[name=scope]').forEach(input => input.addEventListener('change', syncScope));
    $('eventCategory').addEventListener('change', () => { $('prodSearch').value = ''; subcategories(); });
    $('eventSubcategory').addEventListener('change', () => { $('prodSearch').value = ''; filterProducts(); });
    $('prodSearch').addEventListener('input', filterProducts);
    rows.forEach(row => row.querySelector('input').addEventListener('change', renderSelectedProducts));
    $('addEventCategory').addEventListener('click', () => {
        const id = target(); if (!categories.has(id)) return;
        // A whole category already includes its children; keep the list unambiguous.
        if ([...chosenCategories].some(chosen => inside(id, chosen))) return;
        [...chosenCategories].forEach(chosen => { if (inside(chosen, id)) chosenCategories.delete(chosen); });
        chosenCategories.add(id); renderCategories();
    });
    $('selectVisibleProducts').addEventListener('click', () => {
        rows.filter(row => !row.classList.contains('d-none')).forEach(row => { row.querySelector('input').checked = true; });
        renderSelectedProducts();
    });
    syncScope();
}
