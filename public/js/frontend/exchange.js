const frontend_exchange = JSON.parse(document.currentScript.previousElementSibling.textContent);

function printSilently(url) {
    const frame = document.createElement('iframe');
    Object.assign(frame.style, {position: 'absolute', width: '0', height: '0', border: '0'});
    frame.onload = () => { frame.contentWindow.focus(); frame.contentWindow.print(); setTimeout(() => frame.remove(), 60000); };
    frame.src = url;
    document.body.appendChild(frame);
}
document.getElementById('scanReceipt').addEventListener('click', () => {
    InvenScan.open('Scan receipt', code => { document.getElementById('receiptBox').value = code; document.getElementById('lookupForm').requestSubmit(); });
});
if (frontend_exchange.memoUrl) {
window.addEventListener('DOMContentLoaded', () => printSilently(frontend_exchange.memoUrl));
}
