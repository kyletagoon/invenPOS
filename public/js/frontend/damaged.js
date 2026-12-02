function toggleProductMode() {
        const isNew = document.getElementById('isNewProduct').checked;

        // UI Elements
        const existingWrapper = document.getElementById('existingProductWrapper');
        const newWrapper = document.getElementById('newProductWrapper');
        const newCategoryWrapper = document.getElementById('newProductCategoryWrapper');
        const productSelect = document.getElementById('productSelect');
        const newProductInput = document.getElementById('newProductInput');
        const stockActionSelect = document.getElementById('stockActionSelect');
        const reasonSelect = document.getElementById('reasonSelect');

        // 1. Show/Hide Product Inputs
        if (isNew) {
            existingWrapper.classList.add('d-none');
            productSelect.required = false;

            newWrapper.classList.remove('d-none');
            newCategoryWrapper.classList.remove('d-none');
            newProductInput.required = true;

            document.getElementById('stockIndicator').style.display = 'none';
        } else {
            existingWrapper.classList.remove('d-none');
            productSelect.required = true;

            newWrapper.classList.add('d-none');
            newCategoryWrapper.classList.add('d-none');
            newProductInput.required = false;
            newProductInput.value = '';

            updateStockIndicator();
        }

        // 2. Filter Stock Action Options
        Array.from(stockActionSelect.options).forEach(opt => {
            if (isNew) {
                opt.hidden = (opt.value === 'deduct'); // Hide deduct
            } else {
                opt.hidden = (opt.value === 'log_only'); // Hide log_only
            }
        });
        // Auto-select the visible one
        stockActionSelect.value = isNew ? 'log_only' : 'deduct';

        // 3. Filter Reason Options
        Array.from(reasonSelect.options).forEach(opt => {
            if (isNew) {
                // New items can only be Defective on Arrival or Return to Supplier
                if (opt.classList.contains('reason-existing')) opt.hidden = true;
                else opt.hidden = false;
            } else {
                // Existing items can only be Torn, Stained, etc. (Not Defective on Arrival)
                if (opt.classList.contains('reason-new')) opt.hidden = true;
                else opt.hidden = false;
            }
        });

        // Reset reason if the current selection got hidden
        if (reasonSelect.options[reasonSelect.selectedIndex].hidden) {
            reasonSelect.value = isNew ? 'Defective on Arrival' : 'Torn';
        }

        toggleCustomReason();
    }

    // --- CUSTOM REASON LOGIC ---
    function toggleCustomReason() {
        const reason = document.getElementById('reasonSelect').value;
        const wrapper = document.getElementById('customReasonWrapper');
        const input = document.getElementById('customReasonInput');

        if (reason === 'Other') {
            wrapper.classList.remove('d-none');
            input.required = true;
        } else {
            wrapper.classList.add('d-none');
            input.required = false;
            input.value = '';
        }
    }
    document.addEventListener('DOMContentLoaded', toggleCustomReason);

    // --- LIVE STOCK INDICATOR ---
    const productSelect = document.getElementById('productSelect');
    const stockIndicator = document.getElementById('stockIndicator');

    function updateStockIndicator() {
        if (document.getElementById('isNewProduct').checked) return;

        const selectedOption = productSelect.options[productSelect.selectedIndex];
        if (selectedOption.value) {
            const stock = selectedOption.dataset.stock;
            stockIndicator.textContent = `Current Stock: ${stock} pcs`;
            stockIndicator.style.display = 'block';
        } else {
            stockIndicator.style.display = 'none';
        }
    }

    productSelect.addEventListener('change', updateStockIndicator);

    // --- SCANNER LOGIC ---
    function scanProduct() {
        InvenScan.open('Scan Product', code => {
            const options = Array.from(productSelect.options);
            const scanned = String(code).trim().toUpperCase();
            const match = options.find(opt => scanned && [opt.dataset.sku || opt.value, opt.dataset.barcode]
                .some(identifier => identifier && identifier.toUpperCase() === scanned));

            if (match) {
                productSelect.value = match.value;
                updateStockIndicator();
            } else {
                appAlert('Product not found in the dropdown. You can use the "This is a brand new item" switch above.', 'Not Found');
            }
        });
    }

    // Run once on page load to set the correct state
    document.addEventListener('DOMContentLoaded', toggleProductMode);
