@php
    $epay = app(\App\Services\EPaymentReport::class)->rows($from, $to);
    $epayTotals = $epay->groupBy(fn ($r) => strtolower($r->method))->map(fn ($g) => $g->sum('amount'));
    $methodNames = ['gcash' => 'G-Cash', 'maya' => 'Maya', 'bank_transfer' => 'Bank transfer', 'card' => 'Card', 'other' => 'Other'];
@endphp

<div class="row g-3 mb-3">
    @foreach ($epayTotals as $method => $sum)
        <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
            <div class="text-muted small">{{ $methodNames[$method] ?? ucfirst($method) }}</div>
            <div class="fs-4 fw-bold">₱{{ number_format($sum, 2) }}</div>
        </div></div></div>
    @endforeach
    @if ($epay->isNotEmpty())
        <div class="col-6 col-lg-3"><div class="card h-100 border-dark"><div class="card-body">
            <div class="text-muted small">All e-payments</div>
            <div class="fs-4 fw-bold">₱{{ number_format($epay->sum('amount'), 2) }}</div>
        </div></div></div>
    @endif
</div>

<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h5 class="mb-0">E-payments</h5>
        <span class="text-muted small">{{ $epay->count() }} {{ $epay->count() == 1 ? 'payment' : 'payments' }} in this range</span>
    </div>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr>
            <th>Date</th><th>Receipt</th><th>Method</th><th>Full reference</th><th>Cashier</th><th class="text-end">Amount</th>
        </tr></thead>
        <tbody>
            @forelse ($epay as $r)
                @php $m = strtolower($r->method); @endphp
                <tr>
                    <td>{{ \Carbon\Carbon::parse($r->created_at)->format('M d, h:i A') }}</td>
                    <td>@if($r->exchange_id)<a href="{{ route('exchange.memo', $r->exchange_id) }}">Exchange EX-{{ $r->exchange_id }}</a><div class="small text-muted">{{ $r->receipt_no }}</div>@else<a href="{{ route('receipts.index', ['q' => $r->receipt_no]) }}">{{ $r->receipt_no }}</a>@endif</td>
                    <td>{{ $methodNames[$m] ?? ucfirst($m) }}</td>
                    <td>{{ $r->reference_no ?: '-' }}</td>
                    <td>{{ $r->cashier ?? '-' }}</td>
                    <td class="text-end">₱{{ number_format($r->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted">No e-payments in this range.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
    <div class="text-muted small mt-2">Match the reference numbers against the GCash, Maya or bank transaction history to confirm each payment was received.</div>
</div></div>