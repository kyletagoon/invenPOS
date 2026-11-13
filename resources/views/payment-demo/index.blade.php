@extends('payment-demo.layout')
@section('title', 'Cashier payment demo')
@section('content')
<h1 class="h3 mb-1">Automatic payment confirmation demo</h1>
<p class="muted mb-4">Create a request, open the mock wallet, and watch the cashier screen update.</p>
<div class="row g-4">
<div class="col-lg-5"><div class="card"><div class="card-body p-4">
<h2 class="h5">1. Create a demo request</h2>
<form id="demoForm">
<label class="form-label mt-3" for="demoAmount">Amount payable (PHP)</label>
<input id="demoAmount" name="amount" class="form-control form-control-lg" type="number" min="0.01" max="99999999.99" step="0.01" value="550.00" required>
<label class="form-label mt-3" for="demoWallet">Simulated payment method</label>
<select id="demoWallet" name="wallet" class="form-select"><option value="qrph">QR Ph (simulation)</option><option value="gcash">GCash (simulation)</option><option value="maya">Maya (simulation)</option></select>
<button id="createDemo" class="btn btn-brand btn-lg w-100 mt-4">Generate demo QR</button>
</form>
<p id="demoError" class="text-danger small mt-3 mb-0" role="alert"></p>
<hr><div class="small muted">This is a custom simulator, not a live provider or official wallet sandbox. Its QR opens a mock wallet page; it is not a QR Ph payment code.</div>
</div></div><div class="card mt-3"><div class="card-body p-4"><h2 class="h6">Demonstration steps</h2>
<div class="step" id="stepCreate">1 · Create a payment request</div><div class="step" id="stepPending">2 · Customer opens the mock wallet</div><div class="step" id="stepResult">3 · Simulated confirmation reaches the cashier</div>
<div class="small muted mt-3">Phone tip: open this system using your computer’s LAN address before generating the QR. A localhost QR cannot open your computer from a phone. You can also open the mock wallet in another tab.</div>
</div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-body text-center p-4">
<div id="emptyDemo" class="py-5"><div class="display-4 mb-3">↗</div><h2 class="h5">Ready for your demonstration</h2><p class="muted">Generate a demo request to show the QR and payment status here.</p></div>
<section id="demoRequest" hidden>
<div class="small text-uppercase muted mb-2">Demo amount payable</div><div id="requestAmount" class="amount"></div><div id="requestWallet" class="muted mt-1"></div>
<div id="demoStatus" class="status my-3" role="status" aria-live="polite"></div>
<div id="pendingArea"><div><img id="demoQr" class="qr" alt="Demo QR linking only to a mock wallet"></div><div class="small muted">DEMO QR — not a bank or wallet payment code</div><div id="demoCountdown" class="small mt-2"></div>
<a id="openDemoWallet" class="btn btn-brand mt-3" target="_blank" rel="noopener">Open mock customer wallet ↗</a>
<button id="cancelDemo" type="button" class="btn btn-outline-secondary mt-3">Cancel request</button></div>
<div id="resultMessage" class="mt-3" role="status"></div>
<a id="demoReceipt" class="btn btn-outline-success mt-3" target="_blank" rel="noopener" hidden>View / print demo receipt</a>
<div class="reference mt-4" id="demoReference"></div>
<div class="small muted mt-2">Real sales, stock, and cash totals remain unchanged.</div>
</section>
</div></div></div>
</div>
@endsection
@section('scripts')
<script>
(() => {
 const $ = id => document.getElementById(id);
 const csrf = document.querySelector('meta[name=csrf-token]').content;
 const createUrl = @json(route('payment-demo.store'));
 const statusTemplate = @json(route('payment-demo.status', ['payment' => '__ID__']));
 const labels = {qrph:'QR Ph · simulated',gcash:'GCash · simulated',maya:'Maya · simulated'};
 const statuses = {pending:'Pending — waiting for demo payment',succeeded:'PAID — SIMULATED',failed:'Failed — simulated payment declined',expired:'Expired — no payment completed',cancelled:'Cancelled — demonstration stopped'};
 let current = null, timer = null, offset = 0;
 function remember(id) { try {sessionStorage.setItem('invenpos_demo_payment', id);} catch (_) {} }
 function render(data) {
  if (current?.id === data.id && current.status !== 'pending' && data.status === 'pending') return;
  current = data;
  offset = new Date(data.server_time).getTime() - Date.now();
  $('emptyDemo').hidden = true; $('demoRequest').hidden = false;
  $('requestAmount').textContent = '₱' + Number(data.amount).toLocaleString('en-PH', {minimumFractionDigits:2,maximumFractionDigits:2});
  $('requestWallet').textContent = labels[data.wallet];
  $('demoStatus').textContent = statuses[data.status] || 'Unknown demo status';
  $('demoStatus').className = 'status my-3 status-' + data.status;
  const pending = data.status === 'pending';
  $('pendingArea').hidden = !pending;
  $('createDemo').disabled = pending; $('demoAmount').disabled = pending; $('demoWallet').disabled = pending;
  $('createDemo').textContent = pending ? 'Demo request in progress' : 'Generate another demo QR';
  if ($('demoQr').getAttribute('src') !== data.qr_url) $('demoQr').src = data.qr_url;
  $('openDemoWallet').href = data.wallet_url;
  $('demoReceipt').hidden = data.status !== 'succeeded'; $('demoReceipt').href = data.receipt_url;
  $('demoReference').textContent = data.reference;
  $('resultMessage').textContent = pending ? 'Waiting for a simulated result from the mock wallet. No money has been received.' : data.status === 'succeeded' ? 'The simulator confirmed the exact requested amount. This is not proof of a real payment.' : 'No demo payment completed. Generate another request to try again.';
  ['stepCreate','stepPending','stepResult'].forEach(id => $(id).classList.remove('active'));
  $(pending ? 'stepPending' : 'stepResult').classList.add('active');
  remember(data.id); countdown();
 }
 function countdown() {
  if (!current || current.status !== 'pending') return;
  const left = Math.max(0, Math.ceil((new Date(current.expires_at).getTime() - Date.now() - offset) / 1000));
  $('demoCountdown').textContent = left ? `Demo request expires in ${left}s` : 'Checking expiry with the server…';
 }
 async function json(url, options = {}) {
  const response = await fetch(url, {headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},...options});
  if (response.status === 401 || response.status === 419) { location.assign(@json(route('login'))); throw new Error('Please log in again.'); }
  const data = await response.json();
  if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Could not load the demo.');
  return data;
 }
 function schedule() { clearTimeout(timer); if(current?.status === 'pending') timer = setTimeout(poll, 2000); }
 async function poll() {
  const id = current?.id; if (!id) return;
  try {const data = await json(current.status_url); if(current?.id === id) {render(data); $('demoError').textContent='';}}
  catch(error) {$('demoError').textContent = 'Could not check status. No payment is assumed successful. ' + error.message;}
  schedule();
 }
 $('demoForm').addEventListener('submit', async e => {
  e.preventDefault(); if(current?.status === 'pending') return;
  $('createDemo').disabled = true; $('demoError').textContent = '';
  try {render(await json(createUrl,{method:'POST',body:JSON.stringify({amount:$('demoAmount').value,wallet:$('demoWallet').value})})); schedule();}
  catch(error) {$('demoError').textContent=error.message;$('createDemo').disabled=false;}
 });
 $('cancelDemo').addEventListener('click', async () => {
  if(!current || current.status !== 'pending') return;
  $('cancelDemo').disabled=true;
  try {render(await json(current.simulate_url,{method:'POST',body:JSON.stringify({outcome:'cancelled'})}));schedule();}
  catch(error) {$('demoError').textContent=error.message;}
  finally {$('cancelDemo').disabled=false;}
 });
 let saved; try {saved=sessionStorage.getItem('invenpos_demo_payment');} catch (_) {}
 if(saved && /^[a-f0-9-]{36}$/i.test(saved)) json(statusTemplate.replace('__ID__',saved)).then(data=>{render(data);schedule();}).catch(()=>{});
 setInterval(countdown,1000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden && current?.status==='pending') {clearTimeout(timer);poll();}});
})();
</script>
@endsection
