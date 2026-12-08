const frontend_dashboard = JSON.parse(document.currentScript.previousElementSibling.textContent);

    document.getElementById('dashScan').addEventListener('click', () => {
        InvenScan.open('Scan a QR code', code => {
            code = String(code || '').trim();

            if (/^R-(?:\d{6,}|\d{8}-(?:C|E|M|CARD|BANK|O|N)-\d{4,})$/i.test(code)) {
                window.appConfirm('Open receipt ' + code + ' or start an exchange?', () => {
                    window.location = frontend_dashboard.receiptsUrl + '?period=all_time&q=' + encodeURIComponent(code);
                }, {
                    title: 'Receipt scanned', ok: 'View Receipt', btnClass: 'btn-primary', cancel: 'Process Exchange',
                    onCancel: () => { window.location = frontend_dashboard.exchangeUrl + '?receipt=' + encodeURIComponent(code); }
                });
                return;
            }
            fetch(frontend_dashboard.lookupUrl + '?q=' + encodeURIComponent(code), {headers: {Accept: 'application/json'}})
                .then(async response => {
                    const product = await response.json();
                    if (!response.ok || product.error) throw new Error(product.error || 'Product not found.');
                    window.location = frontend_dashboard.productsUrl + '?restock=' + product.id + '&q=' + encodeURIComponent(product.sku);
                }).catch(error => appAlert(error.message, 'Scan failed'));
        });
    });
