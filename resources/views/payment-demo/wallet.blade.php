@extends('payment-demo.layout')
@section('title', 'Mock customer wallet')
@section('content')
<div class="receipt card"><div class="card-body p-4 text-center">
<span class="badge text-bg-warning mb-3">MOCK WALLET · INSTRUCTOR CONTROLS</span>
<h1 class="h4">{{ ['gcash'=>'GCash', 'maya'=>'Maya', 'qrph'=>'QR Ph'][$payment->wallet] }} simulation</h1>
<p class="muted">This is not the real wallet app. No login, PIN, or bank details are needed.</p>
<div class="amount my-4">₱{{ number_format($payment->amount, 2) }}</div>
<div id="walletStatus" class="status mb-3" role="status" aria-live="polite">{{ $payment->status }}</div>
<div id="walletControls" class="d-grid gap-2" @if($payment->status !== 'pending') hidden @endif>
<button class="btn btn-success btn-lg" data-outcome="succeeded">Simulate successful payment</button>
<button class="btn btn-outline-danger" data-outcome="failed">Simulate failed payment</button>
<button class="btn btn-outline-secondary" data-outcome="expired">Simulate expired request</button>
<button class="btn btn-link text-secondary" data-outcome="cancelled">Cancel demonstration</button>
</div>
<div id="walletMessage" class="my-3 small" role="status">The cashier screen checks the simulated status automatically.</div>
<div id="walletError" class="small text-danger" role="alert"></div>
<div class="reference mt-4">{{ $payment->reference() }}</div>
<p class="small muted mt-3 mb-0">No funds move. Real store sales and inventory are unaffected.</p>
</div></div>
@endsection
@section('scripts')
<script>
(() => {
 const controls = document.getElementById('walletControls');
 const buttons = [...controls.querySelectorAll('button')];
 let pending = @json($payment->status === 'pending'), timer, busy = false;
 const statusUrl = @json(route('payment-demo.status', $payment));
 const resultUrl = @json(route('payment-demo.simulate', $payment));
 function render(data) {
  if (!pending && data.status === 'pending') return;
  pending = data.status === 'pending'; controls.hidden = !pending;
  const labels = {pending:'Pending — simulation',succeeded:'PAID — SIMULATED',failed:'Failed — simulation',expired:'Expired — simulation',cancelled:'Cancelled — simulation'};
  const status = document.getElementById('walletStatus'); status.textContent = labels[data.status]; status.className = 'status mb-3 status-' + data.status;
  document.getElementById('walletMessage').textContent = pending ? 'Choose a demonstration outcome. No real money is involved.' : 'Demo result recorded. Return to the cashier tab to see automatic confirmation. No real money was received.';
 }
 async function request(outcome) {
  const response = await fetch(outcome ? resultUrl : statusUrl, {method:outcome?'POST':'GET',
   headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
   ...(outcome ? {body:JSON.stringify({outcome})} : {})});
  if(!response.ok) throw new Error(response.status === 419 ? 'This demo page expired. Reload it and try again.' : 'Could not update the demo. Please retry.');
  render(await response.json());
 }
 async function poll() {
  if(!pending) return;
  try {if(!busy) await request();} catch(error) {document.getElementById('walletError').textContent=error.message;}
  if(pending) timer=setTimeout(poll,2000);
 }
 buttons.forEach(button => button.addEventListener('click',async()=>{
  if(busy || !pending) return; busy=true;clearTimeout(timer);buttons.forEach(b=>b.disabled=true);
  try {await request(button.dataset.outcome);document.getElementById('walletError').textContent='';}
  catch(error) {document.getElementById('walletError').textContent=error.message;}
  finally {busy=false;buttons.forEach(b=>b.disabled=false);if(pending) timer=setTimeout(poll,2000);}
 }));
 render({status:@json($payment->status)}); if(pending) timer=setTimeout(poll,2000);
})();
</script>
@endsection
