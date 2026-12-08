// --- VIEW TOGGLE LOGIC ---
    function setView(view) {
        const listView = document.getElementById('listView');
        const gridView = document.getElementById('gridView');
        const btnList = document.getElementById('btnListView');
        const btnGrid = document.getElementById('btnGridView');
        btnList.setAttribute('aria-pressed', String(view === 'list'));
        btnGrid.setAttribute('aria-pressed', String(view === 'grid'));

        if (view === 'list') {
            listView.classList.remove('d-none');
            gridView.classList.add('d-none');
            btnList.classList.add('active');
            btnGrid.classList.remove('active');
            localStorage.setItem('productView', 'list');
        } else {
            listView.classList.add('d-none');
            gridView.classList.remove('d-none');
            btnGrid.classList.add('active');
            btnList.classList.remove('active');
            localStorage.setItem('productView', 'grid');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const savedView = localStorage.getItem('productView') || 'list';
        setView(savedView);
        const restockId = new URLSearchParams(location.search).get('restock');
        if (restockId) {
            fetch('/products/lookup?id=' + encodeURIComponent(restockId), {headers: {Accept: 'application/json'}})
                .then(async response => {
                    const product = await response.json();
                    if (!response.ok || product.error) throw new Error(product.error || 'Product not found.');
                    openRestockModal(product.id, product.p_name, product.p_quantity, product.reorder_level);
                }).catch(error => appAlert(error.message, 'Restock'));
        }

    });

    // --- RESTOCK LOGIC ---
    function scanToRestock() {
        InvenScan.open(document.getElementById('restockModal').dataset.scanTitle, code => {
            fetch(`/products/lookup?q=${encodeURIComponent(code)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.error) { appAlert(data.error, 'Not Found'); return; }
                    openRestockModal(data.id, data.p_name, data.p_quantity, data.reorder_level);
                })
                .catch(() => appAlert('Could not connect to the server.', 'Error'));
        });
    }

    // NEW: Function to open modal directly without scanning
    function openRestockModal(id, name, qty, reorder) {
        document.getElementById('restockForm').action = `/products/${id}/add-stock`;
        const info = document.getElementById('restockProductInfo');
        const reorderField = document.getElementById('restockReorderLevel');
        reorderField.value = reorder;
        const title = document.createElement('div');
        title.className = 'fw-semibold mb-1';
        title.textContent = name;
        const stock = document.createElement('div');
        stock.className = 'small text-muted';
        stock.textContent = `Current stock: ${qty} ${Number(qty) === 1 ? 'piece' : 'pieces'}`;
        info.replaceChildren(title, stock);
        if (reorderField.readOnly) {
            const level = document.createElement('div');
            level.id = 'restockReorderDisplay';
            level.className = 'small text-muted';
            level.textContent = `Low-stock alert: ${reorder} ${Number(reorder) === 1 ? 'piece' : 'pieces'}`;
            const note = document.createElement('div');
            note.className = 'small text-muted mt-2';
            note.textContent = 'Alert level is set by an admin.';
            info.append(level, note);
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('restockModal')).show();
    }

    // --- LABEL LOGIC ---
    let currentLabelData = null;
    function openLabelModal(productId) {
        fetch(`/products/${productId}/label`)
            .then(res => res.json())
            .then(data => {
                currentLabelData = data;
                document.getElementById('lblName').textContent = data.name;
                document.getElementById('lblPrice').textContent = '₱' + data.price;
                document.getElementById('lblSku').textContent = data.sku;
                document.getElementById('lblSvg').innerHTML = data.svg;
                const svgElement = document.querySelector('#lblSvg svg');
                if (svgElement) { svgElement.style.width = '90px'; svgElement.style.height = '90px'; }
                document.getElementById('labelCopies').value = 1;
                updateLabelPreview();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('labelModal')).show();
            });
    }

    function updateLabelPreview() {
        document.getElementById('lblName').style.display = document.getElementById('toggleName').checked ? 'block' : 'none';
        document.getElementById('lblPrice').style.display = document.getElementById('togglePrice').checked ? 'block' : 'none';
        document.getElementById('lblSku').style.display = document.getElementById('toggleSku').checked ? 'block' : 'none';
    }

    async function printLabel() {
        if (!currentLabelData) return;
        const copiesInput = document.getElementById('labelCopies');
        if (!copiesInput.reportValidity()) return;
        const copies = Number(copiesInput.value);
        const iframe = document.createElement('iframe');
        iframe.style.position = 'absolute';
        iframe.style.width = '0px';
        iframe.style.height = '0px';
        iframe.style.border = 'none';
        document.body.appendChild(iframe);
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(`
            <html>
            <head>
                <title>Print Labels</title>
                <link rel="stylesheet" href="${new URL('/css/frontend/products-index-print.css', window.location.origin).href}">
            </head>
            <body>
                <div class="label-grid" id="grid"></div>

            </body>
            </html>
        `);
        doc.close();

        // Product text must never become HTML or executable JavaScript in the print frame.
        const label = doc.createElement('div');
        label.className = 'label-item';
        function textLine(className, text, visible) {
            const line = doc.createElement('div');
            line.className = className;
            line.textContent = text ?? '';
            line.style.display = visible ? 'block' : 'none';
            return line;
        }
        label.appendChild(textLine('name', currentLabelData.name, document.getElementById('toggleName').checked));
        const svgWrap = doc.createElement('div');
        svgWrap.className = 'svg-wrap';
        const qr = new DOMParser().parseFromString(currentLabelData.svg, 'image/svg+xml').documentElement;
        if (qr.localName !== 'svg') {
            iframe.remove();
            window.appAlert('Unable to prepare the QR label. Reopen the label window and try again.');
            return;
        }
        svgWrap.appendChild(doc.importNode(qr, true));
        label.appendChild(svgWrap);
        label.appendChild(textLine('price', '₱' + currentLabelData.price, document.getElementById('togglePrice').checked));
        label.appendChild(textLine('sku', currentLabelData.sku, document.getElementById('toggleSku').checked));
        const grid = doc.getElementById('grid');
        for (let i = 0; i < copies; i++) grid.appendChild(label.cloneNode(true));

        // Wait for the external print CSS before opening the print dialog.
        try {
            const stylesheet = doc.querySelector('link[rel="stylesheet"]');
            if (!stylesheet.sheet) {
                await new Promise((resolve, reject) => {
                    stylesheet.addEventListener('load', resolve, { once: true });
                    stylesheet.addEventListener('error', reject, { once: true });
                });
            }
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
            setTimeout(() => iframe.remove(), 1000);
        } catch (_) {
            iframe.remove();
            window.appAlert('Could not load the label print layout. Please try again.', 'Print labels');
        }
    }
