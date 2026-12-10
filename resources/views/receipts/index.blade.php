@extends('layouts.bootstrap')
@section('title', 'Receipts')

@section('content')
<h2>Receipts</h2>
<p class="text-muted">
    Find any receipt and print a copy.
    @unless ($isAdmin) Browse your own receipts, or enter the full receipt number or scan its QR to find a receipt from another cashier. @endunless
</p>

@if ($isAdmin)
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Receipt lists">
    <a class="btn {{ ! $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route('receipts.index', array_merge(request()->except(['tab', 'status', 'page']), ['tab' => 'current'])) }}">Completed receipts</a>
    <a class="btn {{ $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route('receipts.index', array_merge(request()->except(['tab', 'status', 'page']), ['tab' => 'archive'])) }}">Voided receipts</a>
</nav>
@if ($archived)<p class="small text-muted">Voided receipts are preserved for audit history and excluded from sales revenue. A void cannot be restored from this list. Archiving a payment method does not void its receipts.</p>@endif
@endif
<form method="GET" action="{{ route('receipts.index') }}" id="rcForm" class="card card-body mb-4">
    @if ($isAdmin)<input type="hidden" name="tab" value="{{ $archived ? 'archive' : 'current' }}">@endif
    <div class="row g-2 align-items-start mb-2">
        
        <!-- Search Input -->
        <div class="col-md-4">
            <label for="rcQ" class="form-label small mb-1 text-muted">Search Receipt</label>
            <div class="input-group">
                <input type="text" name="q" id="rcQ" value="{{ request('q') }}" class="form-control" placeholder="Receipt code, e.g. e1 or E-1" aria-describedby="receiptSearchHelp" maxlength="50" autocomplete="off" data-submit-enter>
                <button type="button" id="rcScan" class="btn btn-dark" aria-label="Scan receipt QR code" title="Scan receipt QR code">
                    @include('partials.qr-icon')
                </button>
            </div>
        </div>
        
        <!-- Quick Select -->
        <div class="col-md-3">
            <label for="rcPeriod" class="form-label small mb-1 text-muted">Period</label>
            <select name="period" id="rcPeriod" class="form-select" data-change="receipt-period-manual">
                <option value="today" @selected($period == 'today')>Today</option>
                <option value="7_days" @selected($period == '7_days')>Last 7 Days</option>
                <option value="this_month" @selected($period == 'this_month')>This Month</option>
            <option value="last_month" @selected($period == 'last_month')>Last Month</option>
                <option value="3_months" @selected($period == '3_months')>Last 3 Months</option>
                <option value="6_months" @selected($period == '6_months')>Last 6 Months</option>
                <option value="this_year" @selected($period == 'this_year')>This Year</option>
                <option value="all_time" @selected($period == 'all_time')>All Time</option>
                @if($period === 'custom')
                    <option value="custom" selected>Custom Dates</option>
                @endif
            </select>
        </div>
        
        <!-- Dates -->
        <div class="col-md-2 col-6">
            <label for="rcFrom" class="form-label small mb-1 text-muted">From</label>
            <input type="date" name="from" id="rcFrom" value="{{ $period === 'all_time' ? '' : request('from', $from->format('Y-m-d')) }}" class="form-control">
        </div>
        
        <div class="col-md-3 col-6">
            <label for="rcTo" class="form-label small mb-1 text-muted">To</label>
            <input type="date" name="to" id="rcTo" value="{{ $period === 'all_time' ? '' : request('to', $to->format('Y-m-d')) }}" class="form-control">
        </div>
    </div>

    <p id="receiptSearchHelp" class="small text-muted mb-3">Enter E1 or E-1. Selected filters apply.</p>

    <!-- Filters -->
    <div class="row g-2 align-items-start">
        <div class="col-md-4">
            <label for="receiptPayment" class="form-label small mb-1 text-muted">Payment method</label>
            <select id="receiptPayment" name="payment" class="form-select"
                @if(array_key_exists(request('payment', 'all'), $archivedPaymentFilters)) aria-describedby="receiptPaymentNote" @endif>
                <option value="all" @selected(request('payment', 'all') === 'all')>All methods</option>
                @if(count($paymentFilters) > 1)
                    <optgroup label="Active">
                        @foreach($paymentFilters as $key => $label)
                            @if($key !== 'all')
                                <option value="{{ $key }}" @selected(request('payment') === $key)>{{ $label }}</option>
                            @endif
                        @endforeach
                    </optgroup>
                @endif
                @if(count($archivedPaymentFilters))
                    <optgroup label="No longer used">
                        @foreach($archivedPaymentFilters as $key => $label)
                            <option value="{{ $key }}" @selected(request('payment') === $key)>{{ $label }} (archived)</option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
            @if(array_key_exists(request('payment', 'all'), $archivedPaymentFilters))
                <p id="receiptPaymentNote" class="small text-muted mt-1 mb-0">This payment type is no longer available at checkout. Its past receipts are still searchable.</p>
            @endif
        </div>
        <div class="col-md-4">
            <label for="receiptArrangement" class="form-label small mb-1 text-muted">Payment arrangement</label>
            <select id="receiptArrangement" name="arrangement" class="form-select">
                <option value="all" @selected(request('arrangement', 'all') === 'all')>All arrangements</option>
                <option value="single" @selected(request('arrangement') === 'single')>Single payment method</option>
                <option value="split" @selected(request('arrangement') === 'split')>Split payment</option>
            </select>
        </div>
        @if ($isAdmin)
            <div class="col-md-4">
                <label for="field-receipts-index-user_id-1" class="form-label small mb-1 text-muted">Cashier</label>
                <select id="field-receipts-index-user_id-1" name="user_id" class="form-select">
                    <option value="">All cashiers</option>
                    @foreach ($people as $p)
                        <option value="{{ $p->id }}" @selected(request('user_id') == $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        
        @unless ($isAdmin)
        <div class="col-md-4">
            <label for="field-receipts-index-status-2" class="form-label small mb-1 text-muted">Status</label>
            <select id="field-receipts-index-status-2" name="status" class="form-select">
                <option value="">All statuses</option>
                <option value="completed" @selected(request('status') === 'completed')>Completed</option>
                <option value="voided" @selected(request('status') === 'voided')>Voided</option>
            </select>
        </div>
        @endunless
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-dark">Apply filters</button>
        <a class="btn btn-outline-secondary" href="{{ route('receipts.index', $isAdmin ? ['tab' => $archived ? 'archive' : 'current'] : []) }}">Clear filters</a>
    </div>
</form>

<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-4">
    <div><div class="text-muted small">{{ $archived ? 'Voided receipts' : 'Completed receipts' }}</div><div class="fs-5 fw-bold">{{ $totals['count'] }}</div></div>
    <div><div class="text-muted small">{{ $archived ? 'Voided value (excluded from sales)' : 'Total' }}</div><div class="fs-5 fw-bold">₱{{ number_format($totals['sum'], 2) }}</div></div>
    
    <div class="text-muted small align-self-end">
        @if($exactLookup)
            Exact receipt lookup across all dates
        @elseif($period === 'all_time')
            Showing All Time
        @else
            {{ $from->format('M d, Y') }} to {{ $to->format('M d, Y') }}
        @endif
    </div>
</div></div>

@if($shortLookup && $sales->isEmpty() && $period !== 'all_time')
<div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2" role="status">
    <span>No matching receipt in this period. The same short code may be used on another date.</span>
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('receipts.index', array_merge(request()->except(['period', 'from', 'to', 'page']), ['period' => 'all_time'])) }}">Search all dates</a>
</div>
@endif

<div class="card mb-3"><div class="table-responsive" role="region" aria-label="Receipts" tabindex="0">
<table class="table table-striped align-middle mb-0">
    <thead><tr><th>Receipt</th><th>Date and time</th><th>Cashier</th><th class="text-end">Pieces</th><th class="text-end">Total</th><th>Payment</th><th>Status</th>@if ($archived)<th>Reason / Remarks</th>@endif<th class="text-end">Actions</th></tr></thead>
    <tbody>
    @forelse ($sales as $s)
        <tr>
            <td class="fw-semibold">{{ $s->receipt_no }}</td>
            <td>{{ $s->created_at->format('M d, Y h:i A') }}</td>
            <td>{{ $s->cashier->name ?? '-' }}</td>
            <td class="text-end">{{ (int) $s->items_sum_quantity }}</td>
            <td class="text-end">₱{{ number_format($s->total, 2) }}</td>
            <td class="small">{{ \App\Support\ReceiptPayment::label($s->payments, (float) $s->total) }}</td>
            <td>
                @if ($s->status === 'voided')
                    <span class="badge bg-danger" title="{{ $s->void_reason }}">Voided</span>
                @else
                    <span class="badge bg-success">Completed</span>
                @endif
                @if (in_array($s->id, $exchangeIds))<span class="badge bg-primary">Already exchanged</span>@endif
            </td>
            @if ($archived)
                <td class="small" style="min-width: 12rem; max-width: 24rem; overflow-wrap: anywhere; white-space: pre-wrap;">{{ filled($s->void_reason) ? $s->void_reason : '—' }}</td>
            @endif
            <td class="text-end">
                <div class="d-flex justify-content-end gap-1">
                    <a class="btn btn-sm btn-outline-secondary py-1 px-2" href="{{ !$isAdmin && $s->user_id !== auth()->id() ? URL::temporarySignedRoute('pos.receipt', now()->addMinutes(10), ['sale' => $s->id, 'copy' => 1, 'viewer' => auth()->id()]) : route('pos.receipt', ['sale' => $s, 'copy' => 1]) }}">View Receipt</a>
                    
                    @if($isAdmin && $s->status === 'completed' && !in_array($s->id, $exchangeIds))
                        <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2" data-action="void-sale" data-sale-id="{{ $s->id }}" data-receipt="{{ $s->receipt_no }}">Void</button>
                    @endif
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="{{ $archived ? 9 : 8 }}" class="text-muted">No receipts found.</td></tr>
    @endforelse
    </tbody>
</table>
</div></div>

{{ $sales->links() }}

<!-- VOID REASON MODAL -->
<div class="modal fade" id="voidModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form data-unsaved="sale void reason" method="POST" id="voidForm" class="modal-content">
            @csrf
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Void Cashier Mistake</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to void receipt <strong id="voidReceiptNo"></strong>?</p>
                
                <div class="alert alert-warning py-2 small">
                    <strong>Note:</strong> Do not use this for customer returns. If a customer wants to swap an item, use the <strong>Exchange</strong> tab instead. 
                    <br><br>
                    Use this Void button <em>only</em> if the cashier made a mistake (e.g., double punching).
                </div>
                
                <label for="field-receipts-index-void_reason-3" class="form-label fw-bold">Reason for voiding</label>
                <input id="field-receipts-index-void_reason-3" type="text" name="void_reason" class="form-control" placeholder="e.g. Double punch, system glitch" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Yes, Void Sale</button>
            </div>
        </form>
    </div>
</div>

<script src="{{ asset('js/frontend/receipts.js') }}"></script>
@endsection
