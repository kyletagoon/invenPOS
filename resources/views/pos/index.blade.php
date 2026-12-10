@extends('layouts.bootstrap')
@section('title', 'Point of Sale')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/pos-index.css') }}">

<style>
    #discPreview {
        margin: 12px 0 16px;
        padding: 12px 16px;
        border: 1px solid #86b99a;
        border-left: 5px solid #198754;
        border-radius: 10px;
        background: #eaf7ee;
        color: #14532d;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.5;
    }

    #discPreview:empty {
        display: none;
    }

    [data-bs-theme="dark"] #discPreview {
        background: #183b2a;
        border-color: #4d9869;
        color: #c5f5d5;
    }
</style>

@php
    $canCustomDiscount = auth()->user()->hasRole('admin');

    $presets = \App\Models\DiscountPreset::whereNull('archived_at')->where('is_active', true)
        ->orderByDesc('id')
        ->get();

    $payQr = collect(['gcash', 'maya', 'bank_transfer'])
        ->mapWithKeys(function ($method) {
            $file = public_path("images/pay-qr/$method.png");

            return [
                $method => file_exists($file)
                    ? asset("images/pay-qr/$method.png") . '?v=' . filemtime($file)
                    : null,
            ];
        })
        ->filter()
        ->all();
@endphp

<div class="row g-3 sc-pos-layout">
    <!-- Products -->
    <div class="col-lg-7">
        <div class="mb-3 sc-pos-heading">
            <div class="sc-eyebrow">Checkout</div>
            <h2 class="mb-1">Point of sale</h2>
            <p class="text-muted mb-0">
                Build a basket and complete the customer’s purchase.
            </p>
        </div>
        <div class="card shadow-sm border-0 sc-pos-products">
            <div class="card-body">
                <div class="input-group input-group-lg mb-2">
                    <input
                        id="search"
                        maxlength="100"
                        aria-label="Search products by name or SKU"
                        class="form-control"
                        autofocus
                        placeholder="Search by name or SKU, or tap the QR button to scan"
                    >

                    <button
                        type="button"
                        class="btn btn-dark px-3"
                        id="scanBtn"
                        aria-label="Scan product QR code"
                        title="Scan product QR code"
                    >
                        @include('partials.qr-icon', ['size' => 24])
                    </button>
                </div>

                <div
                    id="scanNote"
                    role="status"
                    aria-live="polite"
                    class="small mb-2 view-min-height-1-25rem"
                ></div>

                <div id="chips" class="d-flex flex-wrap gap-2 mb-3"></div>
                <div id="grid" class="row g-3 sc-pos-grid"></div>
                <nav class="sc-pos-catalog-nav d-flex align-items-center justify-content-between gap-2 mt-2" aria-label="Product pages">
                    <small id="catalogStatus" role="status" aria-live="polite"></small>
                    <div class="d-flex gap-2">
                        <button type="button" id="catalogPrevious" class="btn btn-sm btn-outline-secondary" disabled>Previous</button>
                        <button type="button" id="catalogNext" class="btn btn-sm btn-outline-secondary" @disabled(!$hasMoreProducts)>Next</button>
                    </div>
                </nav>
            </div>
        </div>
    </div>

    <!-- Current sale -->
    <div class="col-lg-5">
        <div class="card shadow-sm border-0 sc-pos-sale">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="mb-0 fw-bold">Current sale</h5>

                        <small
                            class="text-muted"
                            id="count"
                            role="status"
                            aria-live="polite"
                        >0 items</small>
                    </div>

                    <button
                        type="button"
                        class="btn btn-sm btn-outline-danger"
                        id="newSale"
                    >New sale</button>
                </div>

                <div id="savedReceipt" class="alert alert-success py-2 mb-2 small" hidden>
                    <div id="savedReceiptStatus" role="status" aria-live="polite"></div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <button type="button" id="retryReceipt" class="btn btn-sm btn-outline-secondary">Print receipt</button>
                        <a id="openReceipt" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">Open saved receipt</a>
                    </div>
                </div>
                <div
                    id="cart"
                    role="region"
                    aria-label="Current sale items"
                    tabindex="0"
                    class="view-max-height-400px-overflow-y-auto-padding-right-5px"
                ></div>

                <div class="sc-pos-sale-summary">
                <hr>

                <div class="d-flex justify-content-between mb-2">
                    <span>Subtotal</span>
                    <strong id="subtotal">0.00</strong>
                </div>

                <button
                    type="button"
                    class="btn btn-outline-success btn-sm w-100 mb-3"
                    id="odToggle"
                >Add order discount</button>

                <input type="hidden" id="odType" value="fixed">
                <input type="hidden" id="odValue" value="">

                <div id="odRow" class="d-none">
                    <div class="d-flex justify-content-between text-success fw-semibold mb-2">
                        <span id="odLabel">Order discount</span>
                        <span id="odAmount">0.00</span>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fs-5 fw-bold">Total</span>
                    <strong class="fs-2 fw-bold text-dark" id="total">0.00</strong>
                </div>

                <div id="saveBox" class="d-none">
                    <div class="alert alert-success d-flex justify-content-between align-items-center py-2 px-3 mb-3">
                        <span>You save</span>
                        <strong id="saveAmt">₱0.00</strong>
                    </div>
                </div>

                <div
                    id="error"
                    role="alert"
                    class="alert alert-danger mt-3 d-none"
                ></div>

                <button
                    type="button"
                    id="charge"
                    class="btn btn-danger btn-lg w-100 mt-2 fw-bold"
                    disabled
                >Charge ₱0.00</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Discount window -->
<div
    class="modal fade"
    id="discModal"
    tabindex="-1"
    aria-hidden="true"
    data-bs-theme="{{ auth()->user()->theme ?: 'light' }}"
>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="discTitle">
                        Discount
                    </h5>
                    <div class="small text-muted" id="discSub"></div>
                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>

            <div class="modal-body">
                <!-- Retained for JavaScript; hidden from staff. -->
                <div @class(['d-none' => !$canCustomDiscount])>
                    <div class="btn-group w-100 mb-3" role="group">
                        <button
                            type="button"
                            class="btn btn-dark"
                            id="discFix"
                            @disabled(!$canCustomDiscount)
                        >Fixed (₱)</button>

                        <button
                            type="button"
                            class="btn btn-outline-dark"
                            id="discPct"
                            @disabled(!$canCustomDiscount)
                        >Percentage (%)</button>
                    </div>

                    <label
                        for="discValue"
                        class="form-label fw-semibold small text-uppercase mb-1"
                    >Discount value</label>

                    <div class="input-group input-group-lg">
                        <span class="input-group-text" id="discPre">₱</span>

                        <input
                            id="discValue"
                            type="number"
                            min="0"
                            step="0.01"
                            class="form-control text-center fw-bold"
                            placeholder="0.00"
                            @readonly(!$canCustomDiscount)
                        >

                        <span class="input-group-text d-none" id="discSuf">
                            %
                        </span>
                    </div>
                </div>

                <div
                    id="discWarn"
                    class="text-danger small mt-1 d-none"
                ></div>

                <div
                    id="discPreview"
                    role="status"
                    aria-live="polite"
                ></div>

                <div @class([
                    'small text-uppercase fw-semibold text-muted mb-2',
                    'mt-3' => $canCustomDiscount,
                ])>
                    Approved discounts
                </div>

                <div id="discPresets" class="row g-2">
                    @forelse ($presets as $preset)
                        <div class="col-6 col-md-4">
                            <button
                                type="button"
                                class="btn btn-outline-dark w-100 preset py-2"
                                data-type="{{ $preset->type }}"
                                data-value="{{ $preset->plainValue() }}"
                            >
                                <div class="small fw-semibold view-line-height-1-2">
                                    {{ $preset->name }}
                                </div>

                                <div class="fs-5 fw-bold">
                                    {{ $preset->valueLabel() }}
                                </div>
                            </button>
                        </div>
                    @empty
                        <div class="col-12 text-muted small">
                            No approved discounts are available.
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="modal-footer border-0 pt-0 d-flex">
                @role('admin')
                    <a
                        href="{{ route('discounts.index') }}"
                        class="btn btn-outline-secondary me-auto"
                    >Manage shortcuts</a>
                @endrole

                <button
                    type="button"
                    class="btn btn-outline-danger d-none"
                    id="discRemove"
                >Remove discount</button>

                <button
                    type="button"
                    class="btn btn-dark px-4"
                    id="discConfirm"
                >Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Review window -->
<div
    class="modal fade"
    id="reviewModal"
    tabindex="-1"
    aria-hidden="true"
    data-bs-theme="{{ auth()->user()->theme ?: 'light' }}"
>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0">
                        Review the sale
                    </h5>

                    <div class="small text-muted">
                        This sale has a discount.
                        Please check it before taking payment.
                    </div>
                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>

            <div class="modal-body">
                <div id="reviewLines"></div>
                <div id="reviewTotals" class="mt-3"></div>
            </div>

            <div class="modal-footer border-0 pt-0 d-flex">
                <button
                    type="button"
                    class="btn btn-outline-secondary"
                    data-bs-dismiss="modal"
                >Back to edit</button>

                <button
                    type="button"
                    class="btn btn-danger btn-lg flex-fill fw-bold"
                    id="reviewGo"
                >Continue to payment</button>
            </div>
        </div>
    </div>
</div>

<!-- Payment window -->
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="paymentTitle">
    <div class="modal-dialog modal-dialog-centered sc-payment-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="paymentTitle">Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body sc-payment-body">
                <section class="sc-payment-left" aria-label="Payment summary">
                <div class="sc-payment-balance">
                    <div class="small fw-bold text-muted text-uppercase">
                        Remaining balance
                    </div>

                    <div
                        class="display-4 fw-bold view-color-b5483f"
                        id="payDue"
                    >₱0.00</div>
                </div>

                <dl class="sc-payment-summary">
                    <div>
                        <dt>Order total</dt>
                        <dd id="payOrderTotal">₱0.00</dd>
                    </div>

                    <div>
                        <dt>Payments added</dt>
                        <dd id="payAddedTotal">₱0.00</dd>
                    </div>
                </dl>

                <h6 class="small fw-semibold mb-2">Split payments</h6>
                <p id="payEmpty" class="sc-payment-empty">No payments added yet. Enter an amount, then choose Add split to use another payment method.</p>
                <div id="payLines" class="mb-3"></div>

                <p
                    id="paySplitStatus"
                    class="sc-payment-status"
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                ></p>


                </section>
                <section class="sc-payment-entry" aria-label="Payment entry">
                <div
                    id="methodBar"
                    class="d-flex flex-wrap gap-2 mb-3"
                ></div>
                <p id="paySplitHelp" class="small text-muted" role="status" aria-live="polite"></p>

                <label
                    for="payAmount"
                    class="small fw-bold text-uppercase"
                >Amount received</label>

                <div class="sc-payment-amount-entry">
                <input
                    id="payAmount"
                    type="number"
                    min="0"
                    step="0.01"
                    class="form-control form-control-lg text-start fw-bold fs-3"
                    placeholder="₱0.00"
                >

                    <button type="button" id="payClear" class="btn btn-outline-secondary">Clear amount</button>
                </div>
                <p class="small text-muted sc-payment-entry-help">Type or tap the amount</p>
                <div id="refBox" class="mt-3 d-none">
                    <div class="alert alert-warning small py-2" role="note">
                        <strong>Manual verification required.</strong>
                        Confirm the received funds in the store’s own wallet
                        or bank account before proceeding.
                        A typed reference number does not verify payment.
                    </div>

                    <div id="qrBox" class="text-center mb-3 d-none">
                        <img
                            id="qrImg"
                            alt="Shop QR code"
                            class="border rounded view-max-width-220px-width-100"
                        >

                        <div class="small text-muted mt-1">
                            The customer scans this to pay the shop
                        </div>
                    </div>

                    <div id="otherBox" class="mb-3 d-none">
                        <label
                            for="payOther"
                            class="small fw-bold text-uppercase"
                        >Payment type</label>

                        <input
                            id="payOther"
                            type="text"
                            readonly
                            class="form-control form-control-lg text-center"
                        >
                    </div>

                    <label
                        for="payRef"
                        class="small fw-bold text-uppercase"
                        id="refLabel"
                    >Reference number</label>

                    <input
                        id="payRef"
                        type="text"
                        class="form-control form-control-lg text-center"
                        autocomplete="off"
                    >

                    <div
                        class="small text-muted mt-1"
                        id="refHelp"
                    ></div>

                    <div class="form-check mt-3 p-3 ps-5 border rounded bg-light">
                        <div class="small mb-1">
                            Payment amount to confirm:
                            <strong id="receiptReviewAmount"></strong>
                        </div>

                        <input
                            id="receiptManuallyVerified"
                            class="form-check-input"
                            type="checkbox"
                            disabled
                        >

                        <label
                            class="form-check-label small fw-semibold"
                            for="receiptManuallyVerified"
                        >
                            I checked the received funds in the store’s own
                            account, and the amount and full reference above
                            are correct.
                        </label>
                    </div>
                </div>

                <div id="bills" class="row g-2 mt-2"></div>

                <button
                    type="button"
                    id="payExact"
                    class="btn bill-btn w-100 mt-4 shadow-sm"
                >EXACT AMOUNT</button>

                <div
                    role="alert"
                    id="payError"
                    class="text-danger small mt-2 text-center fw-bold"
                ></div>

                </section>
            </div>
            <div class="modal-footer sc-payment-footer">
                <div class="sc-payment-change" role="status" aria-live="polite" aria-atomic="true">
                    <span id="payLabel" class="text-muted">Change to return</span>
                    <strong id="payDiff">₱0.00</strong>
                </div>
                <div class="sc-payment-actions">
                    <button type="button" id="splitBtn" class="btn btn-outline-secondary">Add split</button>
                    <button type="button" id="proceed" class="btn btn-danger fw-bold">PROCEED</button>
                </div>
            </div>
        </div>
    </div>
</div>

@php
    $frontend_pos = [
        'canCustomDiscount' => $canCustomDiscount,
        'csrf' => csrf_token(),
        'checkoutUrl' => route('pos.checkout'),
        'catalogUrl' => route('pos.catalog'),
        'hasMoreProducts' => $hasMoreProducts,
        'products' => $products,
        'eventPrices' => $eventPrices,
        'categories' => $categories,
        'paymentQr' => $payQr,
        'paymentTypes' => \App\Support\PaymentTypes::current(),
    ];
@endphp

<script type="application/json">@json($frontend_pos)</script>
<script src="{{ asset('js/frontend/pos.js') }}"></script>

<script>
document.getElementById('discModal').addEventListener('show.bs.modal', () => {
    if (frontend_pos.canCustomDiscount) return;

    document.querySelectorAll('#discPresets .preset').forEach(button => {
        const value = Number(button.dataset.value);
        const type = button.dataset.type;

        const exceedsLimit =
            (type === 'fixed' && value > discMax()) ||
            (type === 'percent' && value > MAX_PERCENT);

        button.disabled = exceedsLimit;

        button.title = exceedsLimit
            ? 'This discount exceeds the amount available.'
            : '';
    });
});
</script>

@vite('resources/js/payment-verification.js')
@endsection
