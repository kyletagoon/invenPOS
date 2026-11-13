import {parseReceipt} from './receipts/parse-receipt.js';
const bridge = window.POSReceiptBridge;
const box = document.getElementById('receiptCapture');
if (bridge && box) {
    const $ = id => document.getElementById(id);
    let proof = null, busy = false, version = 0, preview = null, workerPromise = null;
    let progress = () => {};
    let cancelOcr = null;
    const skipped = new Set();
    const confirmed = $('receiptManuallyVerified');
    const uploadInput = $('receiptImageUpload'), cameraInput = $('receiptImageCamera');
    function render() {
        const electronic = bridge.method() !== 'cash';
        const amount=Number($('payAmount').value);
        $('receiptReviewAmount').textContent=amount>0?'₱'+amount.toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2}):'Not entered';
        confirmed.disabled = !electronic || busy || !proof;
        const ready = !electronic || (!busy && proof && confirmed.checked);
        $('proceed').disabled = bridge.pending() || !ready;
        $('splitBtn').disabled = bridge.pending() || !ready;
        $('uploadReceipt').disabled = busy;
        $('captureReceipt').disabled = busy;
    }
    function invalidate() {confirmed.checked = false;render();}
    function reset() {
        cancelOcr?.();cancelOcr=null;
        version++;proof = null;busy = false;confirmed.checked = false;
        $('skipReceiptOcr').classList.add('d-none');
        uploadInput.value='';cameraInput.value='';
        if (preview) URL.revokeObjectURL(preview);preview=null;
        $('receiptPreview').removeAttribute('src');$('receiptPreviewLink').classList.add('d-none');
        $('receiptUploadStatus').textContent='';$('receiptOcrStatus').textContent='';render();
    }
    async function getWorker() {
        if(!workerPromise) {
            workerPromise=import('tesseract.js').then(({createWorker}) => {
                const base=new URL(box.dataset.ocrRoot.replace(/\/$/,'')+'/',location.href);
                return createWorker('eng',1,{workerPath:new URL('worker.min.js',base).href,
                    corePath:new URL('core/',base).href,langPath:new URL('lang',base).href,
                    logger:event=>progress(event),errorHandler:()=>{}});
            }).catch(error=>{workerPromise=null;throw error;});
        }
        return workerPromise;
    }
    async function prepareImage(file) {
        const bitmap=await createImageBitmap(file);
        const scale=Math.min(1,2200/Math.max(bitmap.width,bitmap.height));
        const canvas=document.createElement('canvas');canvas.width=Math.round(bitmap.width*scale);canvas.height=Math.round(bitmap.height*scale);
        const context=canvas.getContext('2d',{willReadFrequently:true});context.fillStyle='white';context.fillRect(0,0,canvas.width,canvas.height);context.drawImage(bitmap,0,0,canvas.width,canvas.height);bitmap.close();
        return canvas;
    }
    async function recognize(file,token) {
        progress=event=>{if(token===version && !skipped.has(token)) $('receiptOcrStatus').textContent=event.status==='recognizing text' ? `Reading receipt: ${Math.round(event.progress*100)}%` : 'Preparing local receipt reader…';};
        try {
            const worker=await getWorker();if(token!==version || skipped.has(token))return;
            const image=await prepareImage(file);if(token!==version || skipped.has(token))return;
            const {data}=await worker.recognize(image);if(token!==version || skipped.has(token))return;
            const suggestion=parseReceipt(data.text);
            bridge.apply(suggestion);
            $('receiptOcrStatus').textContent=suggestion.reference
                ? 'Reference extracted — payment verification required. Check and correct the reference and amount.'
                : 'No reliable reference was found. Read the image and enter the full reference manually.';
        } catch(_) {
            if(token===version && !skipped.has(token)) $('receiptOcrStatus').textContent='The image could not be read automatically. Enter the full reference and amount manually after checking the store account.';
        }
    }
    async function upload(file,token,method,otherType) {
        const body=new FormData();body.append('receipt',file);body.append('method',method);if(method==='other')body.append('other_type',otherType);
        const response=await fetch(box.dataset.uploadUrl,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('#idleLogoutForm input[name=_token]')?.value || ''},body});
        const data=await response.json();if(token!==version)return;
        if(!response.ok)throw new Error(data.errors?Object.values(data.errors).flat().join(' '):data.message || 'Receipt upload failed.');
        if(bridge.lines().some(line=>line.imageHash===data.image_hash))throw new Error('This image is already attached to a split payment. Use a different payment receipt.');
        proof=data;$('receiptPreviewLink').href=data.url;$('receiptUploadStatus').className='small mt-2 text-success';$('receiptUploadStatus').textContent='Receipt image attached privately. Confirm the actual incoming payment before proceeding.';
    }
    async function select(file) {
        if(!file || busy || bridge.method()==='cash')return;
        reset();const token=version;
        if(!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size>5*1024*1024) {
            $('receiptUploadStatus').textContent='Choose a JPG, PNG, or WebP image up to 5 MB.';return;
        }
        const method=bridge.method(),otherType=bridge.otherType();
        if(method==='other' && !otherType) {$('receiptUploadStatus').textContent='Enter the payment type before attaching its receipt.';return;}
        busy=true;bridge.apply({reference:null,amount:null});
        $('payRef').value='';$('payRef').dispatchEvent(new Event('input',{bubbles:true}));
        preview=URL.createObjectURL(file);$('receiptPreview').src=preview;$('receiptPreviewLink').href=preview;$('receiptPreviewLink').classList.remove('d-none');
        $('receiptUploadStatus').textContent='Uploading receipt image…';render();
        $('skipReceiptOcr').classList.remove('d-none');
        const stopped = new Promise(resolve => {
            cancelOcr=()=>{
                skipped.add(token);resolve();
                const previousWorker=workerPromise;workerPromise=null;
                previousWorker?.then(worker=>worker.terminate()).catch(()=>{});
                if(token===version) $('receiptOcrStatus').textContent='OCR skipped. Read the image and enter the full reference and amount manually.';
            };
        });
        const timeout=setTimeout(()=>{if(token===version) cancelOcr?.();},60000);
        const ocr=Promise.race([recognize(file,token),stopped]).finally(()=>{
            clearTimeout(timeout);
            if(token===version){cancelOcr=null;$('skipReceiptOcr').classList.add('d-none');}
        });
        const attached=upload(file,token,method,otherType).catch(error=>{if(token===version) cancelOcr?.();throw error;});
        const results=await Promise.allSettled([attached,ocr]);
        if(token!==version)return;
        if(results[0].status==='rejected') {proof=null;$('receiptUploadStatus').className='small mt-2 text-danger';$('receiptUploadStatus').textContent=results[0].reason.message;}
        busy=false;render();
    }
    $('skipReceiptOcr').addEventListener('click',()=>cancelOcr?.());
    $('uploadReceipt').addEventListener('click',()=>uploadInput.click());
    $('captureReceipt').addEventListener('click',()=>cameraInput.click());
    [uploadInput,cameraInput].forEach(input=>input.addEventListener('change',()=>select(input.files[0])));
    ['payRef','payAmount'].forEach(id=>$(id).addEventListener('input',invalidate));
    $('payOther').addEventListener('input',()=>{if(proof || busy)reset();else invalidate();});
    confirmed.addEventListener('change',render);
    window.PaymentReceipt={reset,render,invalidate,
        details:()=>bridge.method()==='cash'?{}:{proofId:proof?.id,verified:confirmed.checked,imageHash:proof?.image_hash},
        validate:()=>busy?'Wait for receipt upload and reading to finish.':!proof?'Attach a receipt image for this electronic payment.':!confirmed.checked?'Check the received funds in the store account and confirm the amount and reference.':null};
    window.addEventListener('pagehide',()=>{if(preview)URL.revokeObjectURL(preview);workerPromise?.then(worker=>worker.terminate()).catch(()=>{});});
    render();
}
