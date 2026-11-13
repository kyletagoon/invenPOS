@extends('payment-demo.layout')
@section('title', 'Demo receipt — not a real sale')
@section('content')
<div class="receipt card"><div class="card-body p-4">
<h1 class="h4 text-center">DEMONSTRATION RECEIPT</h1>
<p class="text-center fw-bold">PAID — SIMULATED ONLY</p>
<hr><dl><dt>Demo reference</dt><dd class="reference">{{ $payment->reference() }}</dd>
<dt>Requested amount</dt><dd class="fs-3">₱{{ number_format($payment->amount, 2) }}</dd>
<dt>Simulated method</dt><dd>{{ strtoupper($payment->wallet) }}</dd>
<dt>Demo confirmation time</dt><dd>{{ $payment->completed_at->format('M d, Y h:i:s A') }}</dd></dl>
<hr><p class="fw-bold">NOT A SALES RECEIPT. NO MONEY RECEIVED.</p>
<p class="small">This printout is for an instructor demonstration. It is not proof of payment and cannot be used for an exchange. Store sales, payments, and inventory were not changed.</p>
<button type="button" class="btn btn-outline-dark w-100 no-print" onclick="window.print()">Print demo receipt</button>
</div></div>
@endsection
