@extends('layouts.bootstrap')
@section('title', 'Receipts')

@section('content')
<h2>Receipts</h2>
<p class="text-muted">
    Find any receipt and print a copy.
    @unless ($isAdmin) You can see your own receipts from the last 7 days. @endunless
</p>

<form method="GET" action="{{ route('receipts.index') }}" id="rcForm" class="row g-2 mb-3">
    <div class="col-md-3">
        <div class="input-group">
            <input type="text" name="q" id="rcQ" value="{{ request('q') }}" class="form-control" placeholder="Receipt no." autocomplete="off">
            <button type="button" id="rcScan" class="btn btn-dark d-inline-flex align-items-center gap-2" aria-label="Scan the receipt QR code" title="Scan the receipt QR code">
                @include('partials.qr-icon') Scan
            </button>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <input type="date" name="from" id="rcFrom" value="{{ $from->format('Y-m-d') }}" class="form-control" title="From">
    </div>
    <div class="col-6 col-md-2">
        <input type="date" name="to" id="rcTo" value="{{ $to->format('Y-m-d') }}" class="form-control" title="To">
    </div>
    @if ($isAdmin)
        <div class="col-6 col-md-2">
            <select name="user_id" class="form-select">
                <option value="">All cashiers</option>
                @foreach ($people as $p)
                    <option value="{{ $p->id }}" @selected(request('user_id') == $p->id)>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-6 col-md-2">
        <select name="status" class="form-select">
            <option value="">All statuses</option>
            <option value="completed" @selected(request('status') === 'completed')>Completed</option>
            <option value="voided" @selected(request('status') === 'voided')>Voided</option>
            <option value="on_credit" @selected(request('status') === 'on_credit')>On credit</option>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-dark">Search</button></div>
</form>

<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-4">
    <div><div class="text-muted small">Completed receipts</div><div class="fs-5 fw-bold">{{ $totals['count'] }}</div></div>
    <div><div class="text-muted small">Total</div><div class="fs-5 fw-bold">₱{{ number_format($totals['sum'], 2) }}</div></div>
    <div class="text-muted small align-self-end">{{ $from->format('M d, Y') }} to {{ $to->format('M d, Y') }}</div>
</div></div>

<table class="table table-striped align-middle">
    <thead><tr><th>Receipt</th><th>Date and time</th><th>Cashier</th><th class="text-end">Pieces</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($sales as $s)
        <tr>
            <td class="fw-semibold">{{ $s->receipt_no }}</td>
            <td>{{ $s->created_at->format('M d, Y h:i A') }}</td>
            <td>{{ $s->cashier->name ?? '-' }}</td>
            <td class="text-end">{{ (int) $s->items_sum_quantity }}</td>
            <td class="text-end">₱{{ number_format($s->total, 2) }}</td>
            <td>
                @if ($s->status === 'voided')<span class="badge bg-danger">Voided</span>
                @elseif ($s->status === 'on_credit')<span class="badge bg-warning text-dark">On credit</span>
                @else<span class="badge bg-success">Completed</span>@endif
                @if (in_array($s->id, $exchangeIds))<span class="badge bg-primary">Exchange</span>@endif
            </td>
            <td class="text-end">
                <a href="{{ route('pos.receipt', ['sale' => $s, 'copy' => 1]) }}" target="_blank" class="btn btn-sm btn-outline-secondary">View / print copy</a>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-muted">No receipts found.</td></tr>
    @endforelse
    </tbody>
</table>

{{ $sales->links() }}

<script>
    document.getElementById('rcScan').addEventListener('click', () => {
        InvenScan.open('Scan the receipt QR code', code => {
            // Search the whole last year so the date filter cannot hide the receipt
            document.getElementById('rcQ').value = String(code || '').trim();
            document.getElementById('rcFrom').value = @json(now()->subYear()->format('Y-m-d'));
            document.getElementById('rcTo').value = @json(now()->format('Y-m-d'));
            document.getElementById('rcForm').submit();
        });
    });
</script>
@endsection