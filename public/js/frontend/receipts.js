document.getElementById('rcScan').addEventListener('click', () => {
        InvenScan.open('Scan the receipt QR code', code => {
            document.getElementById('rcQ').value = String(code || '').trim();
            document.getElementById('rcPeriod').value = 'all_time';
            document.getElementById('rcFrom').value = '';
            document.getElementById('rcTo').value = '';
            document.getElementById('rcForm').submit();
        });
    });

    function openVoidModal(saleId, receiptNo) {
        document.getElementById('voidReceiptNo').textContent = receiptNo;
        document.getElementById('voidForm').action = `/pos/void/${saleId}`;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('voidModal')).show();
    }

    function printSilently(url) {
        const iframe = document.createElement('iframe');
        iframe.style.position = 'absolute';
        iframe.style.width = '0px';
        iframe.style.height = '0px';
        iframe.style.border = 'none';
        iframe.src = url;
        document.body.appendChild(iframe);
        iframe.onload = function() {
            setTimeout(() => {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
                setTimeout(() => document.body.removeChild(iframe), 2000);
            }, 500);
        };
    }
