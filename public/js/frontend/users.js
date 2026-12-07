function copyPin() {
            const i = document.getElementById('pin');
            i.select();
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(i.value); }
            else { document.execCommand('copy'); }
        }
