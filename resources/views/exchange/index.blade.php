@extends('layouts.bootstrap')
@section('title', 'Exchange')
@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/exchange-index.css') }}">
@php $overview = !$sale && !($receiptMatches && $receiptMatches->total() > 1); @endphp
<div class="sc-exchange-page {{ $overview ? 'sc-exchange-overview' : '' }}">
<div class="sc-exchange-heading">
    <div><h2 class="mb-1">Exchange</h2>
    @if($overview)<p class="text-muted mb-0">Find a receipt, process returned items and review recent exchanges.</p>@endif
    <details class="sc-exchange-rules"><summary>Exchange policy</summary><p class="text-muted mb-0">Exchange for the same or a higher total value. Credit is based on what was originally paid after discounts. Current replacement prices apply; pay any difference. No refunds or unused credit.</p></details></div>
@if($overview)
    <div class="sc-exchange-overview-summary" role="note">
        <div class="d-flex flex-wrap gap-3 mb-1"><strong>1. Find receipt</strong><strong>2. Select returned items</strong><strong>3. Choose replacements</strong><strong>4. Review &amp; complete</strong></div>
        <div>Replacements must cover the return credit. Pay any difference; no refunds or unused credit.</div>
    </div>
@endif
<form method="GET" action="{{ route('exchange.index') }}" class="d-flex flex-wrap gap-2 mb-2" id="lookupForm">
    @if($overview)<label for="receiptBox" class="form-label fw-semibold mb-0 w-100">Receipt number or code</label>@endif
    <input class="form-control view-max-width-360px"  name="receipt" id="receiptBox" value="{{ $receipt }}" placeholder="Receipt code, e.g. e1 or E-1" aria-label="Receipt code or full receipt number" aria-describedby="receiptLookupHelp" maxlength="50" required>
    <button type="button" class="btn btn-dark d-inline-flex align-items-center gap-2" id="scanReceipt" aria-label="Scan receipt QR code" title="Scan receipt QR code">@include('partials.qr-icon', ['size' => 20]) Scan</button>
    <button class="btn btn-outline-dark">Find</button>
<details class="sc-exchange-code-help"><summary>Help</summary>
        <div class="sc-exchange-help-popover"><p id="receiptLookupHelp" class="small text-muted sc-exchange-lookup-help">Use C1, E1 or M1. Full receipt numbers and QR scans also work; codes ignore case and optional dashes.</p></div>
    </details>
    @if($overview)<p class="small text-muted mb-0 w-100">Enter C1, E1 or M1, a full receipt number, or scan the receipt QR code.</p>@endif
</form>
    <nav class="nav nav-pills gap-2" role="tablist" aria-label="Exchange views">
        <button class="btn btn-dark active" id="exchangeWorkTab" data-bs-toggle="tab" data-bs-target="#exchangeWorkPane" type="button" role="tab" aria-controls="exchangeWorkPane" aria-selected="true">New exchange</button>
        <button class="btn btn-outline-secondary" id="exchangeHistoryTab" data-bs-toggle="tab" data-bs-target="#exchangeHistoryPane" type="button" role="tab" aria-controls="exchangeHistoryPane" aria-selected="false">Recent exchanges</button>
    </nav>
</div>
<div class="tab-content sc-exchange-tabs">
<section class="tab-pane show active sc-exchange-workspace" id="exchangeWorkPane" role="tabpanel" aria-labelledby="exchangeWorkTab" tabindex="0">
<div class="sc-exchange-messages">
@if($errors->any())
<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($error)<div class="alert alert-warning">{{ $error }}</div>@endif
</div>
@if($receiptMatches && $receiptMatches->total() > 1)
    <section class="card mb-4" aria-labelledby="receiptMatchesTitle">
        <div class="card-body">
            <h3 id="receiptMatchesTitle" class="h5">Choose the correct receipt</h3>
            <p class="text-muted small">This code matches {{ $receiptMatches->total() }} receipts from different dates. Confirm the purchase date before continuing.</p>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Receipt</th><th>Purchase date</th><th>Cashier</th><th>Payment</th><th class="text-end">Total</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($receiptMatches as $match)
                            <tr>
                                <td>{{ $match->receipt_no }}</td>
                                <td>{{ $match->created_at->format('M d, Y h:i A') }}</td>
                                @if($match->lookup_block_reason)
                                    <td colspan="4" class="small text-muted">{{ $match->lookup_block_reason }}</td>
                                @else
                                    <td style="white-space: normal; overflow-wrap: anywhere;">{{ $match->cashier?->name ?? '—' }}</td>
                                    <td>{{ implode(' + ', \App\Support\ReceiptPayment::displayMethods($match->payments)) }}</td>
                                    <td class="text-end">₱{{ number_format($match->total, 2) }}</td>
                                    <td><a class="btn btn-sm btn-outline-dark" href="{{ route('exchange.index', ['receipt' => $match->receipt_no]) }}">Select receipt</a></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $receiptMatches->links() }}</div>
        </div>
    </section>
@endif
@if($sale)
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm" data-review="exchange" data-review-title="Confirm exchange?" data-review-message="Review the amounts before completing this exchange. Inventory and transaction records will be updated." data-review-ok="Confirm exchange">
    @csrf
    <input type="hidden" name="client_uuid" value="{{ old('client_uuid', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">
    <div class="alert alert-info sc-exchange-receipt"><div class="sc-exchange-receipt-identity"><strong>{{ $sale->receipt_no }}</strong> · {{ $sale->created_at->format('M d, Y h:i A') }}</div><span class="sc-exchange-receipt-help">Select returned items, then replacements worth at least the return credit.</span></div>
    <div class="sc-exchange-columns">
        <div class="sc-exchange-products">
            <div class="card"><div class="card-body">
                <h5>Choose replacement items</h5>
                <div id="replacementContext" class="small text-muted mb-3" role="status"></div>
                <div class="sc-exchange-product-filters">
                <div class="input-group mb-2">
                    <input id="replacementSearch" class="form-control" placeholder="Search items by name or SKU" aria-label="Search replacement items" autocomplete="off">
                    <button type="button" id="scanReplacement" class="btn btn-dark d-inline-flex align-items-center gap-2" aria-label="Scan replacement QR code" title="Scan replacement QR code">@include('partials.qr-icon', ['size' => 20]) Scan</button>
                </div>
                <label class="visually-hidden" for="replacementCategory">Replacement category</label>
                <select id="replacementCategory" class="form-select mb-2"><option value="">All categories</option></select>
                </div>
                <div id="replacementNote" class="small mb-2" role="status" aria-live="polite"></div>
                <div id="replacementCount" class="small text-muted mb-2"></div>
                <div class="exchange-grid-scroll" tabindex="0" role="region" aria-label="Replacement products">
                    <div id="replacementGrid" class="row g-2"></div>
                    <div id="replacementEmpty" class="text-muted p-3 d-none">No items match your search.</div>
                    <button id="moreReplacements" type="button" class="btn btn-outline-dark btn-sm w-100 mt-3 d-none">Show more items</button>
                </div>
            </div></div>
        </div>
        <div class="card sc-exchange-selection">
            <div class="sc-exchange-selection-heading"><h5 class="mb-0">Items &amp; payment</h5></div>
            <div class="sc-exchange-selection-scroll" tabindex="0" role="region" aria-label="Returned items, replacement basket and payment">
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
                    <div class="flex-grow-1 view-min-width-0" ><strong class="exchange-product-name">{{ $item->p_name }}</strong><div class="small text-muted">₱{{ number_format($line['paid_cents'] / 100, 2) }} paid each · {{ $line['left'] }} returnable</div></div>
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
            <details class="sc-exchange-item-review mb-3"><summary>Review selected items</summary><ul id="exchangeReview" class="small ps-3 mt-2"></ul></details>
                <div id="exchangePayment" class="border rounded p-3 mb-3 d-none">
                    <label for="exchangePaymentMethod" class="form-label small">Top-up payment method</label>
                    <select id="exchangePaymentMethod" name="payment[method]" class="form-select mb-2">
                        @php
                            $availablePayments = \App\Support\PaymentTypes::current();
                            $builtInPayments = $availablePayments->filter(fn ($type) => \App\Support\PaymentTypes::method($type->name_key) !== 'other');
                            $otherPayments = $availablePayments->filter(fn ($type) => \App\Support\PaymentTypes::method($type->name_key) === 'other');
                        @endphp
                        @foreach ($builtInPayments as $type)
                            @php
                                $method = \App\Support\PaymentTypes::method($type->name_key);
                            @endphp
                            <option value="{{ $method }}" @selected(old('payment.method', 'cash') === $method)>{{ $type->name }}</option>
                        @endforeach
                        @if ($otherPayments->isNotEmpty())
                            <option value="other" @selected(old('payment.method', 'cash') === 'other')>Other saved payment type</option>
                        @endif
                        @if ($availablePayments->isEmpty())
                            <option value="">No payment methods available</option>
                        @endif
                    </select>
                    <label for="exchangePaymentAmount" class="form-label small">Amount received</label>
                    <input id="exchangePaymentAmount" name="payment[amount]" type="number" min="0.01" step="0.01" value="{{ old('payment.amount') }}" class="form-control mb-2">
                    <button type="button" id="exchangeExact" class="btn btn-outline-dark btn-sm w-100 mb-2">Exact amount</button>
                    <div id="exchangeOtherBox" class="d-none"><label for="exchangeOtherType" class="form-label small">Payment type</label>
                        <input id="exchangeOtherType" name="payment[other_type]" list="savedPaymentTypes" maxlength="40" value="{{ old('payment.other_type') }}" placeholder="Choose a saved payment type" class="form-control mb-2">
                        @include('partials.payment-type-options')
                    </div>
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
            </div>
        </div>
    </div>
    <section class="card sc-exchange-review" aria-label="Review exchange">
        <div class="card-body">
            <div id="exchangeStatus" role="status" class="sc-exchange-status"></div>
            <div class="sc-exchange-review-row">
                <div class="sc-exchange-totals">
                    <div><span>Return credit</span><strong id="returnCredit">₱0.00</strong></div>
                    <div><span>Replacement value</span><strong id="replacementValue">₱0.00</strong></div>
                    <div class="sc-exchange-topup"><span>Additional payment</span><strong id="topUpAmount">₱0.00</strong></div>
                </div>
                <div class="sc-exchange-actions">
                    <button type="button" class="btn btn-outline-secondary sc-exchange-payment-link" aria-controls="exchangePayment">Enter top-up</button>
                    <button class="btn btn-danger" id="submitBtn" disabled>Complete exchange</button>
                    <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </div>
        </div>
    </section>
    <template id="replacementRowTemplate">
        <div class="replacement-row border rounded p-2 mb-2">
            <input type="hidden" class="replacement-product" data-field="product_id">
            <div class="d-flex justify-content-between gap-2 align-items-start">
                <div class="replacement-thumbnail exchange-thumbnail"></div>
                <div class="small flex-grow-1 view-min-width-0" ><strong class="replacement-name exchange-product-name"></strong><div class="replacement-sku text-muted"></div></div>
                <button type="button" class="btn btn-outline-danger btn-sm remove-replacement">Remove</button>
            </div>
            <label class="d-flex align-items-center gap-2 small mt-2">Replacement quantity
                <input class="form-control form-control-sm replacement-qty view-max-width-90px" data-field="quantity" type="number" min="1" step="1" value="1"  required>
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
@if($overview)
    <div class="sc-exchange-overview-history">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><h5 class="mb-0">Recent exchanges</h5><span class="badge rounded-pill bg-secondary">{{ $recent->count() }} recent {{ $recent->count() === 1 ? 'exchange' : 'exchanges' }}</span></div>
        @include('exchange._history')
    </div>
@endif
</section>
<section class="tab-pane sc-exchange-history" id="exchangeHistoryPane" role="tabpanel" aria-labelledby="exchangeHistoryTab" tabindex="0">
<h5 class="mb-3">Recent exchanges</h5>
@include('exchange._history')
</section>
</div>
</div>
@php
$frontend_exchange = [
    'memoUrl' => session('print_memo_url')
];
@endphp
<script type="application/json">@json($frontend_exchange)</script>
<script src="{{ asset('js/frontend/exchange.js') }}"></script>
<script src="{{ asset('js/frontend/exchange-workspace.js') }}"></script>
@endsection
