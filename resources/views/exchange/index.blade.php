@extends('layouts.bootstrap')
@section('title', 'Exchange')
@section('content')
<h2>Exchange</h2>
<p class="text-muted">Exchange for the same or a higher total value. Credit is based on what was originally paid after discounts. Current replacement prices apply; pay any difference. No refunds or unused credit.</p>
@if($errors->any())
<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($error)<div class="alert alert-warning">{{ $error }}</div>@endif
<form method="GET" action="{{ route('exchange.index') }}" class="d-flex gap-2 mb-4" id="lookupForm">
    <input class="form-control" style="max-width:360px" name="receipt" id="receiptBox" value="{{ $receipt }}" placeholder="Receipt number (R-000012 or 12)" aria-label="Receipt number" required>
    <button type="button" class="btn btn-dark d-inline-flex align-items-center gap-2" id="scanReceipt" aria-label="Scan receipt QR code" title="Scan receipt QR code">@include('partials.qr-icon', ['size' => 20]) Scan</button>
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
    .exchange-thumbnail {width:64px;height:64px;flex:0 0 64px;overflow:hidden;border-radius:6px;background:var(--bs-tertiary-bg);}
    .exchange-thumbnail img {width:100%;height:100%;object-fit:contain;}
    .exchange-thumbnail-placeholder {height:100%;display:flex;align-items:center;justify-content:center;text-align:center;font-size:.7rem;color:var(--bs-secondary-color);}
</style>
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm">
    @csrf
    <input type="hidden" name="client_uuid" value="{{ old('client_uuid', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">
    <div class="alert alert-info"><strong>{{ $sale->receipt_no }}</strong> · {{ $sale->created_at->format('M d, Y h:i A') }}<br>Select items being returned, then choose a replacement basket. Replacement quantities may differ; its total must cover the return credit.</div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3"><div class="card-body">
                <h5>Choose replacement items</h5>
                <div id="replacementContext" class="small text-muted mb-3" role="status"></div>
                <div class="input-group mb-2">
                    <input id="replacementSearch" class="form-control" placeholder="Search items by name or SKU" aria-label="Search replacement items" autocomplete="off">
                    <button type="button" id="scanReplacement" class="btn btn-dark d-inline-flex align-items-center gap-2" aria-label="Scan replacement QR code" title="Scan replacement QR code">@include('partials.qr-icon', ['size' => 20]) Scan</button>
                </div>
                <label class="visually-hidden" for="replacementCategory">Replacement category</label>
                <select id="replacementCategory" class="form-select mb-2"><option value="">All categories</option></select>
                <div id="replacementNote" class="small mb-2" role="status" aria-live="polite"></div>
                <div id="replacementCount" class="small text-muted mb-2"></div>
                <div class="exchange-grid-scroll">
                    <div id="replacementGrid" class="row g-2"></div>
                    <div id="replacementEmpty" class="text-muted p-3 d-none">No items match your search.</div>
                    <button id="moreReplacements" type="button" class="btn btn-outline-dark btn-sm w-100 mt-3 d-none">Show more items</button>
                </div>
            </div></div>
        </div>
        <div class="col-lg-5">
            <h5>Items being returned</h5>
            <div class="form-check mb-1">
                <input id="exchangeAll" class="form-check-input" type="checkbox">
                <label for="exchangeAll" class="form-check-label">Exchange all returnable items</label>
            </div>
            <div class="small text-muted mb-3">Selects all remaining return quantities. Choose the replacement basket separately.</div>
            @foreach($lines as $line)
            @php $item = $line['item']; @endphp
            <section class="card mb-3 exchange-line" data-line="{{ $item->id }}" data-product="{{ $item->product_id }}" data-paid="{{ $line['paid_cents'] }}" data-credit="{{ $line['line_credit_cents'] }}" data-original-qty="{{ $item->quantity }}" data-previous="{{ $line['already_returned'] }}" data-name="{{ $item->p_name }}">
                <div class="card-header d-flex align-items-center gap-2">
                    <div class="exchange-thumbnail" data-return-thumbnail>
                        @if($item->product?->image_url)
                            <img src="{{ $item->product->image_url }}" alt="{{ $item->p_name }}" loading="lazy" decoding="async">
                        @else
                            <span class="exchange-thumbnail-placeholder">No image</span>
                        @endif
                    </div>
                    <div class="flex-grow-1" style="min-width:0"><strong class="exchange-product-name">{{ $item->p_name }}</strong><div class="small text-muted">₱{{ number_format($line['paid_cents'] / 100, 2) }} paid each · {{ $line['left'] }} returnable</div></div>
                </div>
                <div class="card-body">
                    <div class="form-check mb-2">
                        <input id="include-{{ $item->id }}" class="form-check-input select-return" type="checkbox">
                        <label for="include-{{ $item->id }}" class="form-check-label small">Include this item</label>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-5"><label class="form-label small" for="return-{{ $item->id }}">Return quantity</label>
                            <input id="return-{{ $item->id }}" class="form-control return-qty" name="returns[{{ $item->id }}][quantity]" type="number" min="0" max="{{ $line['left'] }}" step="1" placeholder="Qty" inputmode="numeric" value="{{ old('returns.'.$item->id.'.quantity') ?: '' }}">
                        </div>
                        <div class="col-7"><label class="form-label small" for="condition-{{ $item->id }}">Condition</label>
                            <select id="condition-{{ $item->id }}" class="form-select" name="returns[{{ $item->id }}][condition]">
                                <option value="good" @selected(old('returns.'.$item->id.'.condition', 'good') === 'good')>Good — return to stock</option>
                                <option value="damaged" @selected(old('returns.'.$item->id.'.condition') === 'damaged')>Damaged — keep out of stock</option>
                            </select>
                        </div>
                    </div>
                    <div class="small mt-2 line-status" role="status"></div>
                </div>
            </section>
            @endforeach
            <div class="card mb-3"><div class="card-body">
                <h5>Replacement basket</h5>
                <div id="replacementCart"></div>
                <div id="replacementCartEmpty" class="small text-muted">Select return quantities, then click product cards to add replacements.</div>
            </div></div>
            <label class="form-label" for="reason">Reason (optional)</label>
            <input class="form-control mb-3" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}">
            <div class="card mb-3"><div class="card-body">
                <h5>Review exchange</h5><ul id="exchangeReview" class="small ps-3"></ul>
                <div id="exchangeStatus" role="status" class="mb-3"></div>
                <div class="d-flex justify-content-between mb-2"><span>Return credit</span><strong id="returnCredit">₱0.00</strong></div>
                <div class="d-flex justify-content-between mb-2"><span>Replacement value</span><strong id="replacementValue">₱0.00</strong></div>
                <div class="d-flex justify-content-between border-top pt-2 mb-3"><span>Additional payment</span><strong id="topUpAmount">₱0.00</strong></div>
                <div id="exchangePayment" class="border rounded p-3 mb-3 d-none">
                    <label for="exchangePaymentMethod" class="form-label small">Top-up payment method</label>
                    <select id="exchangePaymentMethod" name="payment[method]" class="form-select mb-2">
                        <option value="cash" @selected(old('payment.method', 'cash') === 'cash')>Cash</option>
                        <option value="gcash" @selected(old('payment.method') === 'gcash')>G-Cash</option>
                        <option value="maya" @selected(old('payment.method') === 'maya')>Maya</option>
                        <option value="bank_transfer" @selected(old('payment.method') === 'bank_transfer')>Bank transfer</option>
                        <option value="card" @selected(old('payment.method') === 'card')>Card</option>
                        <option value="other" @selected(old('payment.method') === 'other')>Other</option>
                    </select>
                    <label for="exchangePaymentAmount" class="form-label small">Amount received</label>
                    <input id="exchangePaymentAmount" name="payment[amount]" type="number" min="0.01" step="0.01" value="{{ old('payment.amount') }}" class="form-control mb-2">
                    <button type="button" id="exchangeExact" class="btn btn-outline-dark btn-sm w-100 mb-2">Exact amount</button>
                    <div id="exchangeOtherBox" class="d-none"><label for="exchangeOtherType" class="form-label small">Payment type</label>
                        <input id="exchangeOtherType" name="payment[other_type]" maxlength="40" value="{{ old('payment.other_type') }}" class="form-control mb-2"></div>
                    <div id="exchangeReferenceBox" class="d-none">
                        <div class="alert alert-warning small py-2">Confirm received funds in the store’s own wallet or bank account. A reference number does not verify payment.</div>
                        <label for="exchangeReference" class="form-label small">Full reference number</label>
                        <input id="exchangeReference" name="payment[reference_no]" maxlength="40" value="{{ old('payment.reference_no') }}" class="form-control mb-2" autocomplete="off">
                        <div class="form-check mb-2"><input id="exchangeVerified" name="payment[manually_verified]" type="checkbox" value="1" class="form-check-input">
                            <label for="exchangeVerified" class="form-check-label small">I checked the incoming payment and confirmed the amount and reference.</label></div>
                    </div>
                    <div class="d-flex justify-content-between small"><span>Cash change</span><strong id="exchangeChange">₱0.00</strong></div>
                    <div id="exchangePaymentError" class="small text-danger mt-2" role="status"></div>
                </div>
                <button class="btn btn-danger" id="submitBtn" disabled>Complete exchange</button>
                <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div></div>
        </div>
    </div>
    <template id="replacementRowTemplate">
        <div class="replacement-row border rounded p-2 mb-2">
            <input type="hidden" class="replacement-product" data-field="product_id">
            <div class="d-flex justify-content-between gap-2 align-items-start">
                <div class="replacement-thumbnail exchange-thumbnail"></div>
                <div class="small flex-grow-1" style="min-width:0"><strong class="replacement-name exchange-product-name"></strong><div class="replacement-sku text-muted"></div></div>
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
<div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Receipt</th><th>By</th><th>Reason</th><th>Top-up</th><th>Actions</th></tr></thead><tbody>
@forelse($recent as $exchange)
<tr><td>{{ $exchange->created_at->format('M d, h:i A') }}</td><td>{{ $exchange->sale->receipt_no }}</td><td>{{ $exchange->user->name ?? '-' }}</td><td>{{ $exchange->reason }}</td><td>₱{{ number_format($exchange->top_up_amount, 2) }}</td><td><button type="button" class="btn btn-sm btn-outline-secondary" onclick="printSilently('{{ route('exchange.memo', $exchange) }}')">Print memo</button></td></tr>
@empty<tr><td colspan="6">No exchanges yet.</td></tr>@endforelse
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
