@extends('layouts.bootstrap')
@section('title', 'Exchange')
@section('content')
<h2>Exchange</h2>
<p class="text-muted">One-for-one: the same product, even if its price changed, or another product at the same unit price originally paid after discounts. No refunds or additional payment.</p>
@if($errors->any())
<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($error)<div class="alert alert-warning">{{ $error }}</div>@endif
<form method="GET" action="{{ route('exchange.index') }}" class="d-flex gap-2 mb-4" id="lookupForm">
    <input class="form-control" style="max-width:360px" name="receipt" id="receiptBox" value="{{ $receipt }}" placeholder="Receipt number (R-000012 or 12)" aria-label="Receipt number" required>
    <button type="button" class="btn btn-dark" id="scanReceipt">Scan</button>
    <button class="btn btn-outline-dark">Find</button>
</form>
@if($sale)
<style>
    .exchange-product {transition:box-shadow .15s;overflow:hidden;}
    .exchange-product:hover:not(:disabled) {box-shadow:0 4px 12px rgba(0,0,0,.15);}
    .exchange-product:focus-visible {outline:3px solid var(--bs-primary);outline-offset:2px;}
    .exchange-product:disabled {opacity:.6;}
    .exchange-product .product-photo {height:110px;width:100%;object-fit:contain;background:var(--bs-tertiary-bg);}
    .exchange-grid-scroll {max-height:65vh;overflow-y:auto;padding:3px;}
    .exchange-line.active-return {border:2px solid var(--bs-primary);}
    .exchange-product-name {overflow-wrap:anywhere;}
</style>
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm">
    @csrf
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">
    <div class="alert alert-info"><strong>{{ $sale->receipt_no }}</strong> · {{ $sale->created_at->format('M d, Y h:i A') }}<br>Set the return quantity, then choose replacements from the grid. Each returned item needs one eligible replacement.</div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3"><div class="card-body">
                <h5>Choose replacement items</h5>
                <label for="activeReturnLine" class="form-label small">Replacing this receipt item</label>
                <select id="activeReturnLine" class="form-select mb-2">
                    @foreach($lines as $line)
                    <option value="{{ $line['item']->id }}">{{ $line['item']->p_name }} · ₱{{ number_format($line['paid_cents'] / 100, 2) }} paid each</option>
                    @endforeach
                </select>
                <div id="replacementContext" class="small text-muted mb-3" role="status"></div>
                <div class="input-group mb-2">
                    <input id="replacementSearch" class="form-control" placeholder="Search eligible items by name or SKU" aria-label="Search replacement items" autocomplete="off">
                    <button type="button" id="scanReplacement" class="btn btn-dark" aria-label="Scan replacement QR code">@include('partials.qr-icon', ['size' => 22]) Scan</button>
                </div>
                <label class="visually-hidden" for="replacementCategory">Replacement category</label>
                <select id="replacementCategory" class="form-select mb-2"><option value="">All eligible categories</option></select>
                <div id="replacementNote" class="small mb-2" role="status" aria-live="polite"></div>
                <div id="replacementCount" class="small text-muted mb-2"></div>
                <div class="exchange-grid-scroll">
                    <div id="replacementGrid" class="row g-2"></div>
                    <div id="replacementEmpty" class="text-muted p-3 d-none">No eligible items match your search.</div>
                    <button id="moreReplacements" type="button" class="btn btn-outline-dark btn-sm w-100 mt-3 d-none">Show more items</button>
                </div>
            </div></div>
        </div>
        <div class="col-lg-5">
            <h5>Items being returned</h5>
            @foreach($lines as $line)
            @php $item = $line['item']; @endphp
            <section class="card mb-3 exchange-line" data-line="{{ $item->id }}" data-product="{{ $item->product_id }}" data-paid="{{ $line['paid_cents'] }}" data-name="{{ $item->p_name }}">
                <div class="card-header"><strong>{{ $item->p_name }}</strong><div class="small text-muted">₱{{ number_format($line['paid_cents'] / 100, 2) }} paid each · {{ $line['left'] }} returnable</div></div>
                <div class="card-body">
                    <div class="row g-2 mb-2">
                        <div class="col-5"><label class="form-label small" for="return-{{ $item->id }}">Return quantity</label>
                            <input id="return-{{ $item->id }}" class="form-control return-qty" name="returns[{{ $item->id }}][quantity]" type="number" min="0" max="{{ $line['left'] }}" step="1" value="{{ old('returns.'.$item->id.'.quantity', 0) }}">
                        </div>
                        <div class="col-7"><label class="form-label small" for="condition-{{ $item->id }}">Condition</label>
                            <select id="condition-{{ $item->id }}" class="form-select" name="returns[{{ $item->id }}][condition]">
                                <option value="good" @selected(old('returns.'.$item->id.'.condition', 'good') === 'good')>Good — return to stock</option>
                                <option value="damaged" @selected(old('returns.'.$item->id.'.condition') === 'damaged')>Damaged — keep out of stock</option>
                            </select>
                        </div>
                    </div>
                    <div class="replacements"></div>
                    <button type="button" class="btn btn-outline-primary btn-sm browse-replacements">Choose replacements</button>
                    <div class="small mt-2 line-status" role="status"></div>
                </div>
            </section>
            @endforeach
            <label class="form-label" for="reason">Reason (optional)</label>
            <input class="form-control mb-3" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}">
            <div class="card mb-3"><div class="card-body">
                <h5>Review exchange</h5><ul id="exchangeReview" class="small ps-3"></ul>
                <div id="exchangeStatus" role="status" class="mb-3"></div>
                <button class="btn btn-danger" id="submitBtn" disabled>Complete exchange</button>
                <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div></div>
        </div>
    </div>
    <template id="replacementRowTemplate">
        <div class="replacement-row border rounded p-2 mb-2">
            <input type="hidden" data-field="sale_item_id">
            <input type="hidden" class="replacement-product" data-field="product_id">
            <div class="d-flex justify-content-between gap-2 align-items-start">
                <div class="small"><strong class="replacement-name exchange-product-name"></strong><div class="replacement-sku text-muted"></div></div>
                <button type="button" class="btn btn-outline-danger btn-sm remove-replacement">Remove</button>
            </div>
            <label class="d-flex align-items-center gap-2 small mt-2">Replacement quantity
                <input class="form-control form-control-sm replacement-qty" data-field="quantity" type="number" min="1" step="1" value="1" style="max-width:90px" required>
            </label>
        </div>
    </template>
</form>
@php
    $exchangeGridData = ['products' => $products, 'categories' => $categories, 'previous' => old('items', [])];
@endphp
<script type="application/json" id="exchangeGridData">@json($exchangeGridData)</script>
@vite('resources/js/exchange-grid.js')
@endif
<h5 class="mt-4">Recent exchanges</h5>
<div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Receipt</th><th>By</th><th>Reason</th><th>Actions</th></tr></thead><tbody>
@forelse($recent as $exchange)
<tr><td>{{ $exchange->created_at->format('M d, h:i A') }}</td><td>{{ $exchange->sale->receipt_no }}</td><td>{{ $exchange->user->name ?? '-' }}</td><td>{{ $exchange->reason }}</td><td><button type="button" class="btn btn-sm btn-outline-secondary" onclick="printSilently('{{ route('exchange.memo', $exchange) }}')">Print memo</button></td></tr>
@empty<tr><td colspan="5">No exchanges yet.</td></tr>@endforelse
</tbody></table></div>
<script>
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
@if(session('print_memo_url'))
window.addEventListener('DOMContentLoaded', () => printSilently(@json(session('print_memo_url'))));
@endif
</script>
@endsection
