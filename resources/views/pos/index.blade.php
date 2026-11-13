@extends('layouts.bootstrap')
@section('title', 'Point of Sale')

@section('content')
<style>
    .product-card { cursor: pointer; transition: box-shadow .15s, transform .15s; border: 1px solid rgba(0,0,0,.05); }
    .product-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,.1); transform: translateY(-2px); }
    
    .product-card .ph { height: 110px; background: var(--bs-secondary-bg); display: flex; align-items: center;
                        justify-content: center; font-size: 2rem; color: var(--bs-secondary-color); }
    
    .bill-btn { background: #B5483F; color: #fff; font-size: 1.2rem; padding: .6rem 0; border: 0; font-weight: 600; }
    .bill-btn:hover { background: #9c3c34; color: #fff; }
    
    .disc-bar { background: #e8f5ec; color: #146c43; border: 1px solid #badbcc; }
    
    .qty-input { 
        max-width: 50px; 
        text-align: center; 
        font-weight: bold; 
        border-color: #dee2e6;
    }
    .qty-input:focus { border-color: #B5483F; box-shadow: 0 0 0 0.25rem rgba(181, 72, 63, 0.25); }
    .qty-input::-webkit-outer-spin-button,
    .qty-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .qty-input[type=number] { -moz-appearance: textfield; }
</style>

@php
    $presets = \App\Models\DiscountPreset::where('is_active', true)->orderByDesc('id')->get();
    $payQr = collect(['gcash', 'maya', 'bank_transfer'])
        ->mapWithKeys(function ($m) {
            $file = public_path("images/pay-qr/$m.png");
            return [$m => file_exists($file) ? asset("images/pay-qr/$m.png") . '?v=' . filemtime($file) : null];
        })->filter()->all();
@endphp

<div class="mb-3">
    <div class="text-uppercase small text-muted fw-bold">Checkout</div>
    <h2 class="mb-0 fw-bold">Point of sale</h2>
</div>

<div class="row g-3">
    <!-- Products -->
    <div class="col-lg-7">
        <div class="card shadow-sm border-0"><div class="card-body">
            <div class="input-group input-group-lg mb-2">
                <input id="search" class="form-control" autofocus placeholder="Search by name or SKU, or tap the QR button to scan">
                <button type="button" class="btn btn-dark px-3" id="scanBtn" aria-label="Scan product QR code" title="Scan product QR code">
                    @include('partials.qr-icon', ['size' => 24])
                </button>
            </div>
            <div id="scanNote" class="small mb-2" style="min-height:1.25rem"></div>
            <div id="chips" class="d-flex flex-wrap gap-2 mb-3"></div>
            <div id="grid" class="row g-2"></div>
        </div></div>
    </div>

    <!-- Current sale -->
    <div class="col-lg-5">
        <div class="card shadow-sm border-0"><div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div><h5 class="mb-0 fw-bold">Current sale</h5><small class="text-muted" id="count">0 items</small></div>
                <button class="btn btn-sm btn-outline-danger" id="newSale">Clear</button>
            </div>

            <div id="cart" style="max-height:400px;overflow-y:auto; padding-right: 5px;"></div>
            <hr>

            <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><strong id="subtotal">0.00</strong></div>
            <button type="button" class="btn btn-outline-success btn-sm w-100 mb-3" id="odToggle">Add order discount</button>
            <input type="hidden" id="odType" value="fixed">
            <input type="hidden" id="odValue" value="">
            <div id="odRow" class="d-none">
                <div class="d-flex justify-content-between text-success fw-semibold mb-2">
                    <span id="odLabel">Order discount</span><span id="odAmount">0.00</span>
                </div>
            </div>

            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>VATable sales</span><span id="vatable">0.00</span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-3">
                <span id="vatLabel">VAT</span><span id="vatAmount">0.00</span>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fs-5 fw-bold">Total</span><strong class="fs-2 fw-bold text-dark" id="total">0.00</strong>
            </div>

            <div id="saveBox" class="d-none">
                <div class="alert alert-success d-flex justify-content-between align-items-center py-2 px-3 mb-3">
                    <span>You save</span><strong id="saveAmt">₱0.00</strong>
                </div>
            </div>

            <div id="error" class="alert alert-danger mt-3 d-none"></div>
            <button id="charge" class="btn btn-danger btn-lg w-100 mt-2 fw-bold" disabled>Charge ₱0.00</button>
        </div></div>
    </div>
</div>

<!-- Discount window -->
<div class="modal fade" id="discModal" tabindex="-1" aria-hidden="true" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="discTitle">Discount</h5>
                    <div class="small text-muted" id="discSub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="btn-group w-100 mb-3" role="group">
                    <button type="button" class="btn btn-dark" id="discFix">Fixed (₱)</button>
                    <button type="button" class="btn btn-outline-dark" id="discPct">Percentage (%)</button>
                </div>

                <label class="form-label fw-semibold small text-uppercase mb-1">Discount value</label>
                <div class="input-group input-group-lg">
                    <span class="input-group-text" id="discPre">₱</span>
                    <input id="discValue" type="number" min="0" step="0.01" class="form-control text-center fw-bold" placeholder="0.00">
                    <span class="input-group-text d-none" id="discSuf">%</span>
                </div>
                <div id="discWarn" class="text-danger small mt-1 d-none"></div>
                <div id="discPreview" class="small text-muted mt-1" style="min-height:1.25rem"></div>

                <div class="small text-uppercase fw-semibold text-muted mt-3 mb-2">Quick discounts</div>
                <div id="discPresets" class="row g-2">
                    @forelse ($presets as $p)
                        <div class="col-6 col-md-4">
                            <button type="button" class="btn btn-outline-dark w-100 preset py-2" data-type="{{ $p->type }}" data-value="{{ $p->plainValue() }}">
                                <div class="small fw-semibold" style="line-height:1.2">{{ $p->name }}</div>
                                <div class="fs-5 fw-bold">{{ $p->valueLabel() }}</div>
                            </button>
                        </div>
                    @empty
                        <div class="col-12 text-muted small">No shortcuts yet.</div>
                    @endforelse
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex">
                @role('admin')
                    <a href="{{ route('discounts.index') }}" class="btn btn-outline-secondary me-auto">Manage shortcuts</a>
                @endrole
                <button type="button" class="btn btn-outline-danger d-none" id="discRemove">Remove discount</button>
                <button type="button" class="btn btn-dark px-4" id="discConfirm">Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Review window -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold mb-0">Review the sale</h5>
                    <div class="small text-muted">This sale has a discount. Please check it before taking payment.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="reviewLines"></div>
                <div id="reviewTotals" class="mt-3"></div>
            </div>
            <div class="modal-footer border-0 pt-0 d-flex">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back to edit</button>
                <button type="button" class="btn btn-danger btn-lg flex-fill fw-bold" id="reviewGo">Continue to payment</button>
            </div>
        </div>
    </div>
</div>

<!-- Payment window -->
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static" data-bs-theme="{{ auth()->user()->theme ?: 'light' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content border-0 shadow">
        <div class="modal-header border-0 pb-0">
            <h5 class="modal-title fw-bold">Payment</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <div class="text-center mb-3">
                <div class="small fw-bold text-muted text-uppercase">Amount Payable</div>
                <div class="display-4 fw-bold" style="color:#B5483F" id="payDue">₱0.00</div>
            </div>

            <div id="payLines" class="mb-3"></div>
            <div id="methodBar" class="d-flex flex-wrap gap-2 mb-3"></div>

            <label class="small fw-bold text-uppercase">Amount received</label>
            <input id="payAmount" type="number" min="0" step="0.01" class="form-control form-control-lg text-center fw-bold fs-3" placeholder="₱0.00">
            <div class="d-flex justify-content-between small mt-1">
                <span class="text-muted">Type or tap the amount</span>
                <a href="#" id="payClear" class="text-danger fw-bold">Clear</a>
            </div>

            <div id="refBox" class="mt-3 d-none">
                <div class="alert alert-warning small py-2" role="note"><strong>Manual verification required.</strong> Confirm the received funds in the store’s own wallet or bank account before proceeding. A typed reference number does not verify payment.</div>
                <div id="qrBox" class="text-center mb-3 d-none">
                    <img id="qrImg" alt="Shop QR code" class="border rounded" style="max-width:220px;width:100%">
                    <div class="small text-muted mt-1">The customer scans this to pay the shop</div>
                </div>
                <div id="otherBox" class="mb-3 d-none">
                    <label class="small fw-bold text-uppercase">Payment type</label>
                    <input id="payOther" type="text" maxlength="40" autocomplete="off" class="form-control form-control-lg text-center" placeholder="Example: PayPal, Coins.ph">
                </div>
                <div id="receiptCapture" class="border rounded p-3 my-3" data-upload-url="{{ route('payment-evidence.store') }}" data-ocr-root="{{ asset('ocr') }}">
                    <label class="form-label fw-bold">Electronic payment receipt image <span class="text-danger">*</span></label>
                    <div class="d-flex flex-wrap gap-2">
                        <button id="uploadReceipt" type="button" class="btn btn-outline-dark">Upload receipt</button>
                        <button id="captureReceipt" type="button" class="btn btn-outline-dark">Take photo</button>
                    </div>
                    <input id="receiptImageUpload" class="d-none" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Upload payment receipt image">
                    <input id="receiptImageCamera" class="d-none" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" aria-label="Capture payment receipt photo">
                    <div class="small text-muted mt-2">JPG, PNG or WebP, up to 5 MB. Take photo uses a supported phone/tablet camera. OCR reads locally and does not authenticate payment.</div>
                    <a id="receiptPreviewLink" class="d-none d-block mt-2" target="_blank" rel="noopener"><img id="receiptPreview" alt="Attached payment receipt" style="max-width:100%;max-height:160px;object-fit:contain"></a>
                    <div id="receiptUploadStatus" class="small mt-2" role="status" aria-live="polite"></div>
                    <div id="receiptOcrStatus" class="small text-muted" role="status" aria-live="polite"></div>
                    <button id="skipReceiptOcr" type="button" class="btn btn-link btn-sm px-0 d-none">Skip OCR and enter reference manually</button>
                </div>
                <label class="small fw-bold text-uppercase" id="refLabel">Reference number</label>
                <input id="payRef" type="text" class="form-control form-control-lg text-center" autocomplete="off">
                <div class="small text-muted mt-1" id="refHelp"></div>
                <div class="form-check mt-3 p-3 ps-5 border rounded bg-light">
                    <div class="small mb-1">Payment amount to confirm: <strong id="receiptReviewAmount"></strong></div>
                    <input id="receiptManuallyVerified" class="form-check-input" type="checkbox" disabled>
                    <label class="form-check-label small fw-semibold" for="receiptManuallyVerified">I checked the received funds in the store’s own account, and the amount and full reference above are correct.</label>
                </div>
            </div>

            <div id="bills" class="row g-2 mt-2"></div>
            <button type="button" id="payExact" class="btn bill-btn w-100 mt-2 shadow-sm">EXACT AMOUNT</button>

            <div class="d-flex justify-content-between align-items-center mt-4 p-3 bg-light rounded">
                <span class="fs-5 fw-bold" id="payLabel">Remaining</span><strong class="fs-3 fw-bold" id="payDiff">₱0.00</strong>
            </div>
            <div id="payError" class="text-danger small mt-2 text-center fw-bold"></div>
        </div>
        <div class="modal-footer border-0 pt-0 d-flex gap-2">
            <button type="button" id="splitBtn" class="btn btn-outline-secondary">Add split</button>
            <button type="button" id="proceed" class="btn btn-danger btn-lg flex-fill fw-bold">PROCEED</button>
        </div>
    </div></div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';
const CHECKOUT_URL = '{{ route('pos.checkout') }}';
const PRODUCTS = @json($products);
const EVENT_PRICES = @json(app(\App\Services\PricingService::class)->priceMap());
PRODUCTS.forEach(p => {
  const e = EVENT_PRICES[p.id];
  if (e) { p.regular_price = p.selling_price; p.selling_price = e.price; p.event = e.name; }
});
const CATEGORIES = @json($categories);
const VAT_RATE = {{ (float) config('vat.rate', 12) }};
const VAT_INCLUSIVE = {{ config('vat.inclusive', true) ? 'true' : 'false' }};
const MAX_PERCENT = 100;
const METHODS = { cash: 'Cash', gcash: 'G-Cash', maya: 'Maya', bank_transfer: 'Bank transfer', card: 'Card', other: 'Other' };
const BILLS = [10, 20, 50, 100, 200, 300, 400, 500, 1000];
const REF_METHODS = ['gcash', 'maya', 'bank_transfer', 'card', 'other'];
const PAY_QR = @json($payQr);

const el = id => document.getElementById(id);
const r2 = n => Math.round(n * 100) / 100;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

let cart = [];
let activeCat = null;
let uuid = makeUuid();
let checkoutPending = false;
el('payModal').addEventListener('hide.bs.modal', e => { if (checkoutPending) e.preventDefault(); });
let pay = { lines: [], method: 'cash', amount: '', ref: '', other: '' };
let disc = { mode: 'item', index: null, type: 'fixed' };

function makeUuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = Math.random() * 16 | 0;
    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
  });
}

function discountOf(type, value, amount) {
  value = parseFloat(value) || 0;
  if (type === 'fixed') return r2(Math.min(Math.max(value, 0), amount));
  if (type === 'percent') return r2(amount * Math.min(Math.max(value, 0), MAX_PERCENT) / 100);
  return 0;
}

function lineTotal(l) {
  const unit = l.price - discountOf(l.dtype, l.dvalue, l.price);
  return r2(unit * l.qty);
}

function cartSubtotal() { return r2(cart.reduce((s, l) => s + lineTotal(l), 0)); }

function totals() {
  const subtotal = cartSubtotal();
  const od = discountOf(el('odType').value, el('odValue').value, subtotal);
  const base = r2(subtotal - od);
  let vat, total;
  if (VAT_INCLUSIVE) {
    total = base;
    vat = r2(base - base / (1 + VAT_RATE / 100));
  } else {
    vat = r2(base * VAT_RATE / 100);
    total = r2(base + vat);
  }
  return { subtotal, od, base, vat, total, vatable: r2(total - vat) };
}

function itemSaved(l) { return r2(discountOf(l.dtype, l.dvalue, l.price) * l.qty); }
function eventSaved(l) { return r2(Math.max(0, (l.regular || l.price) - l.price) * l.qty); }
function totalSaved(t) { return r2(cart.reduce((s, l) => s + itemSaved(l) + eventSaved(l), 0) + t.od); }
function hasManualDiscount() { return cart.some(l => discountOf(l.dtype, l.dvalue, l.price) > 0) || totals().od > 0; }

function limitDiscount(type, raw, maxAmount) {
  let v = parseFloat(raw);
  if (isNaN(v) || v <= 0) return [raw, ''];
  if (type === 'percent' && v > MAX_PERCENT) return [String(MAX_PERCENT), 'Discount cannot go above ' + MAX_PERCENT + '%.'];
  if (type === 'fixed' && v > maxAmount) return [maxAmount.toFixed(2), 'Discount cannot be more than ₱' + maxAmount.toFixed(2) + '.'];
  return [raw, ''];
}

function filtered() {
  const q = el('search').value.trim().toLowerCase();
  return PRODUCTS.filter(p =>
    p.p_quantity > 0 && 
    (!activeCat || p.category_id === activeCat) &&
    (!q || [p.p_name, p.sku, p.barcode].some(v => (v || '').toLowerCase().includes(q))));
}

function renderChips() {
  const chip = (id, label) =>
    `<button class="btn btn-sm rounded-pill ${activeCat === id ? 'btn-danger' : 'btn-outline-secondary'}" onclick="setCat(${id === null ? 'null' : id})">${esc(label)}</button>`;
  el('chips').innerHTML = chip(null, 'All') + CATEGORIES.map(c => chip(c.id, c.category_name)).join('');
}

function setCat(id) { activeCat = id; renderChips(); renderGrid(); }

function renderGrid() {
  const list = filtered();
  el('grid').innerHTML = list.length ? list.map(p => `
    <div class="col-6 col-md-4">
      <div class="product-card card h-100" onclick="addById(${p.id})">
        ${p.image_url
          ? `<img loading="lazy" decoding="async" src="${esc(p.image_url)}" class="card-img-top" style="height:110px;object-fit:cover" alt="">`
          : `<div class="ph">${esc(p.p_name.charAt(0).toUpperCase())}</div>`}
        <div class="card-body p-2">
          <div class="fw-bold small text-truncate">${esc(p.p_name)}</div>
          <div class="text-muted" style="font-size: 0.7rem; margin-bottom: 4px;">${esc(p.sub_category_name)}</div>
          
          ${p.event ? `<span class="badge bg-danger mb-1">${esc(p.event)}</span>` : ''}
          <div class="text-muted small mb-1">${p.p_quantity} in stock</div>
          <div class="d-flex justify-content-between align-items-center">
            <span>${p.event ? `<s class="text-muted small">₱${p.regular_price.toFixed(2)}</s> ` : ''}<strong class="text-dark">₱${p.selling_price.toFixed(2)}</strong></span>
            <span class="btn btn-sm btn-outline-danger px-2 py-0 fw-bold">+</span>
          </div>
        </div>
      </div>
    </div>`).join('') : '<p class="text-muted">No products found.</p>';
}

function addById(id) {
  const p = PRODUCTS.find(x => x.id === id);
  if (!p) return;
  if (p.p_quantity < 1) { appAlert(p.p_name + ' is out of stock.', 'Out of stock'); return; }
  const found = cart.find(l => l.id === id);
  if (found) { 
      found.qty = Math.min(found.qty + 1, p.p_quantity); 
  } else {
    cart.push({
      id: p.id, name: p.p_name, price: p.selling_price,
      regular: p.regular_price ?? p.selling_price, event: p.event || null,
      stock: p.p_quantity, qty: 1, dtype: 'fixed', dvalue: '',
    });
  }
  renderCart();
}

function setQty(i, val) {
    let v = parseInt(val) || 1;
    let l = cart[i];
    l.qty = Math.min(l.stock, Math.max(1, v));
    renderCart();
}

function renderCart() {
  el('count').textContent = cart.reduce((s, l) => s + l.qty, 0) + ' items';
  el('cart').innerHTML = cart.length ? cart.map((l, i) => {
    const d = discountOf(l.dtype, l.dvalue, l.price);
    const how = l.dtype === 'percent' ? ' (' + (parseFloat(l.dvalue) || 0) + '%)' : '';
    const gross = r2(l.price * l.qty);
    return `
    <div class="border rounded p-2 mb-2 bg-white shadow-sm">
      <div class="d-flex justify-content-between align-items-start">
        <div class="pe-2">
          <div class="fw-bold text-dark" style="line-height: 1.2;">${esc(l.name)}${l.event ? ` <span class="badge bg-danger ms-1">${esc(l.event)}</span>` : ''}</div>
          <div class="text-muted small mt-1">${l.event ? `<s>₱${l.regular.toFixed(2)}</s> ` : ''}₱${l.price.toFixed(2)} each</div>
        </div>
        <div class="text-end flex-shrink-0">
          ${d > 0 ? `<div class="small text-muted"><s>₱${gross.toFixed(2)}</s></div>` : ''}
          <div class="fw-bold fs-6 text-dark" id="lt${i}">₱${lineTotal(l).toFixed(2)}</div>
        </div>
      </div>
      
      <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
        <!-- CLEAN QTY CONTROLS -->
        <div class="input-group input-group-sm" style="width: 110px;">
            <button class="btn btn-outline-secondary px-2" onclick="changeQty(${i},-1)">−</button>
            <input type="number" class="form-control qty-input p-1" value="${l.qty}" min="1" max="${l.stock}" onfocus="this.dataset.previous = this.value; this.value = ''" onblur="if (!this.value) this.value = this.dataset.previous" onchange="setQty(${i}, this.value)" aria-label="Quantity">
            <button class="btn btn-outline-secondary px-2" onclick="changeQty(${i},1)">+</button>
        </div>
        
        <div class="d-flex gap-1">
            <button type="button" class="btn btn-sm ${d > 0 ? 'btn-success' : 'btn-outline-success'} py-1 px-2" onclick="openDisc('item',${i})" title="Discount">%</button>
            <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2" onclick="removeItem(${i})">Remove item</button>
        </div>
      </div>
      ${d > 0 ? `
      <div class="disc-bar rounded px-2 py-1 mt-2 small d-flex justify-content-between align-items-center">
        <span><strong>Discount −₱${d.toFixed(2)} each</strong>${how} · saves ₱${(d * l.qty).toFixed(2)}</span>
        <a href="#" class="text-danger fw-bold text-decoration-none" onclick="clearItemDisc(${i});return false">X</a>
      </div>` : ''}
    </div>`;
  }).join('') : '<div class="text-center text-muted py-5 fw-semibold">Cart is empty.</div>';
  update();
}

function clearItemDisc(i) { cart[i].dtype = 'fixed'; cart[i].dvalue = ''; renderCart(); }
function changeQty(i, d) { const l = cart[i]; l.qty = Math.min(l.stock, Math.max(1, l.qty + d)); renderCart(); }
function removeItem(i) { cart.splice(i, 1); renderCart(); }

function update() {
  const [odFixed] = limitDiscount(el('odType').value, el('odValue').value, cartSubtotal());
  if (odFixed !== el('odValue').value) el('odValue').value = odFixed;

  cart.forEach((l, i) => { const c = el('lt' + i); if (c) c.textContent = '₱' + lineTotal(l).toFixed(2); });
  const t = totals();
  el('subtotal').textContent = t.subtotal.toFixed(2);

  el('odRow').classList.toggle('d-none', !(t.od > 0));
  el('odAmount').textContent = '−₱' + t.od.toFixed(2);
  el('odLabel').textContent = 'Order discount' + (el('odType').value === 'percent' ? ' (' + (parseFloat(el('odValue').value) || 0) + '%)' : '');
  el('odToggle').textContent = t.od > 0 ? 'Edit order discount' : 'Add order discount';
  el('odToggle').className = 'btn btn-sm w-100 mb-3 ' + (t.od > 0 ? 'btn-success' : 'btn-outline-success');

  el('vatable').textContent = t.vatable.toFixed(2);
  el('vatLabel').textContent = 'VAT (' + VAT_RATE + '%)' + (VAT_INCLUSIVE ? ' included' : '');
  el('vatAmount').textContent = t.vat.toFixed(2);
  el('total').textContent = t.total.toFixed(2);

  const saved = totalSaved(t);
  el('saveBox').classList.toggle('d-none', !(saved > 0));
  el('saveAmt').textContent = '₱' + saved.toFixed(2);

  el('charge').textContent = 'Charge ₱' + t.total.toFixed(2);
  el('charge').disabled = cart.length === 0;
}

function discMax() { return disc.mode === 'item' ? cart[disc.index].price : cartSubtotal(); }

function setDiscType(type) {
  disc.type = type;
  el('discFix').className = 'btn ' + (type === 'fixed' ? 'btn-dark' : 'btn-outline-dark');
  el('discPct').className = 'btn ' + (type === 'percent' ? 'btn-dark' : 'btn-outline-dark');
  el('discPre').classList.toggle('d-none', type !== 'fixed');
  el('discSuf').classList.toggle('d-none', type !== 'percent');
  el('discValue').placeholder = type === 'fixed' ? '0.00' : '0';
  el('discValue').value = '';
  onDiscInput();
}

function onDiscInput() {
  const input = el('discValue');
  const [v, warn] = limitDiscount(disc.type, input.value, discMax());
  if (v !== input.value) input.value = v;
  el('discWarn').textContent = warn;
  el('discWarn').classList.toggle('d-none', !warn);

  const amt = discountOf(disc.type, input.value, discMax());
  if (amt <= 0) {
    el('discPreview').textContent = '';
  } else if (disc.mode === 'item') {
    el('discPreview').textContent = 'Takes off ₱' + amt.toFixed(2) + ' per item. New price: ₱' + (cart[disc.index].price - amt).toFixed(2) + '.';
  } else {
    el('discPreview').textContent = 'Takes off ₱' + amt.toFixed(2) + ' from the whole sale.';
  }

  const typed = parseFloat(input.value) || 0;
  document.querySelectorAll('.preset').forEach(b =>
    b.classList.toggle('active', b.dataset.type === disc.type && typed > 0 && parseFloat(b.dataset.value) === typed));
}

function openDisc(mode, index) {
  if (mode === 'order' && !cart.length) return;
  disc = { mode, index: index ?? null, type: 'fixed' };

  let type, value;
  if (mode === 'item') {
    const l = cart[index];
    type = l.dtype; value = l.dvalue;
    el('discTitle').textContent = 'Item discount';
    el('discSub').textContent = l.name + ' · ₱' + l.price.toFixed(2) + ' each';
  } else {
    type = el('odType').value; value = el('odValue').value;
    el('discTitle').textContent = 'Order discount';
    el('discSub').textContent = 'Applies to the whole sale';
  }

  setDiscType(type);
  el('discValue').value = value;
  onDiscInput();
  el('discRemove').classList.toggle('d-none', !(parseFloat(value) > 0));
  bootstrap.Modal.getOrCreateInstance(el('discModal')).show();
}

el('discFix').addEventListener('click', () => setDiscType('fixed'));
el('discPct').addEventListener('click', () => setDiscType('percent'));
el('discValue').addEventListener('input', onDiscInput);

el('discPresets').addEventListener('click', e => {
  const b = e.target.closest('.preset');
  if (!b) return;
  setDiscType(b.dataset.type);
  el('discValue').value = b.dataset.value;
  onDiscInput();
});

el('discConfirm').addEventListener('click', () => {
  const typed = parseFloat(el('discValue').value) || 0;
  const value = typed > 0 ? String(el('discValue').value) : '';

  if (disc.mode === 'item') {
    const l = cart[disc.index];
    l.dtype = disc.type;
    l.dvalue = value;
    renderCart();
  } else {
    el('odType').value = disc.type;
    el('odValue').value = value;
    update();
  }
  bootstrap.Modal.getOrCreateInstance(el('discModal')).hide();
});

el('discRemove').addEventListener('click', () => { el('discValue').value = ''; el('discConfirm').click(); });
el('odToggle').addEventListener('click', e => { e.preventDefault(); openDisc('order'); });

function showReview() {
  const t = totals();
  el('reviewLines').innerHTML = cart.map(l => {
    const d = discountOf(l.dtype, l.dvalue, l.price);
    const gross = r2(l.price * l.qty);
    return `
    <div class="d-flex justify-content-between border-bottom py-2">
      <div>
        <div class="fw-bold">${esc(l.name)} <span class="text-muted">× ${l.qty}</span></div>
        <div class="small text-muted">${l.event ? `<s>₱${l.regular.toFixed(2)}</s> ` : ''}₱${l.price.toFixed(2)} each</div>
        ${d > 0 ? `<div class="small text-success fw-bold">Discount −₱${d.toFixed(2)} each (−₱${(d * l.qty).toFixed(2)} total)</div>` : ''}
      </div>
      <div class="text-end">
        ${d > 0 ? `<div class="small text-muted"><s>₱${gross.toFixed(2)}</s></div>` : ''}
        <strong class="fs-6">₱${lineTotal(l).toFixed(2)}</strong>
      </div>
    </div>`;
  }).join('');

  let html = `<div class="d-flex justify-content-between"><span>Subtotal</span><strong>₱${t.subtotal.toFixed(2)}</strong></div>`;
  if (t.od > 0) {
    html += `<div class="d-flex justify-content-between text-success fw-bold"><span>${esc(el('odLabel').textContent)}</span><span>−₱${t.od.toFixed(2)}</span></div>`;
  }
  const saved = totalSaved(t);
  if (saved > 0) {
    html += `<div class="alert alert-success d-flex justify-content-between py-2 px-3 my-2 fw-bold"><span>Customer saves</span><strong>₱${saved.toFixed(2)}</strong></div>`;
  }
  html += `<div class="d-flex justify-content-between align-items-center mt-3"><span class="fs-5 fw-bold">Total to pay</span><strong class="fs-2 fw-bold text-dark">₱${t.total.toFixed(2)}</strong></div>`;
  el('reviewTotals').innerHTML = html;

  bootstrap.Modal.getOrCreateInstance(el('reviewModal')).show();
}

el('reviewGo').addEventListener('click', () => {
  const m = el('reviewModal');
  m.addEventListener('hidden.bs.modal', openPay, { once: true });
  bootstrap.Modal.getOrCreateInstance(m).hide();
});

function dueNow() { return r2(Math.max(0, totals().total - pay.lines.reduce((s, l) => s + l.amount, 0))); }
function payFail(msg) { el('payError').textContent = msg; }

function renderPay() {
  el('payDue').textContent = '₱' + dueNow().toFixed(2);
  el('payLines').innerHTML = pay.lines.map((l, i) => `
    <div class="d-flex justify-content-between small border-bottom py-1">
      <span>${METHODS[l.method]}${l.method === 'other' && l.other ? ': ' + esc(l.other) : ''}${l.ref ? ' (' + esc(l.ref) + ')' : ''}</span>
      <span>₱${l.amount.toFixed(2)} <a href="#" class="text-danger ms-2 fw-bold" onclick="removeLine(${i});return false">X</a></span>
    </div>`).join('');

  el('methodBar').innerHTML = Object.entries(METHODS).map(([v, label]) =>
    `<button type="button" class="btn btn-sm ${pay.method === v ? 'btn-danger fw-bold' : 'btn-outline-secondary'}" onclick="setPayMethod('${v}')">${label}</button>`).join('');

  el('bills').style.display = pay.method === 'cash' ? '' : 'none';
  el('refBox').classList.toggle('d-none', pay.method === 'cash');

  const qr = PAY_QR[pay.method];
  el('qrBox').classList.toggle('d-none', !qr);
  if (qr) el('qrImg').src = qr;

  const isRef = REF_METHODS.includes(pay.method);
  el('otherBox').classList.toggle('d-none', pay.method !== 'other');
  const pr = el('payRef');
  pr.inputMode = 'text';
  pr.maxLength = 40;
  pr.placeholder = 'Full reference from the payment receipt';
  el('refLabel').textContent = 'Full payment reference number';
  el('refHelp').textContent = isRef ? "Verify the incoming payment in the store’s account, then review the full reference extracted from the image. Correct any OCR errors." : '';
  window.PaymentReceipt?.render();
}

function renderDiff() {
  const diff = r2(dueNow() - (parseFloat(pay.amount) || 0));
  el('payDiff').textContent = '₱' + Math.abs(diff).toFixed(2);
  el('payLabel').textContent = diff > 0 ? 'Remaining' : 'Change';
  
  if (diff <= 0) {
      el('payDiff').className = 'fs-3 fw-bold text-success';
  } else {
      el('payDiff').className = 'fs-3 fw-bold text-danger';
  }
}

function setPayMethod(m) {
  window.PaymentReceipt?.reset();
  pay.method = m; pay.ref = ''; pay.other = '';
  el('payRef').value = ''; el('payOther').value = '';
  pay.amount = m === 'cash' ? '' : (dueNow() > 0 ? dueNow().toFixed(2) : '');
  el('payAmount').value = pay.amount;
  payFail('');
  renderPay(); renderDiff();
  if (m !== 'cash') setTimeout(() => el(m === 'other' ? 'payOther' : 'payRef').focus(), 60);
}

function addBill(b) { pay.amount = r2(b).toFixed(2); el('payAmount').value = pay.amount; window.PaymentReceipt?.invalidate(); payFail(''); renderDiff(); }
function removeLine(i) { pay.lines.splice(i, 1); renderPay(); renderDiff(); }

el('bills').innerHTML = BILLS.map(b => `<div class="col-4"><button type="button" class="bill-btn w-100 shadow-sm" onclick="addBill(${b})">${b}</button></div>`).join('');

el('payAmount').addEventListener('input', e => { pay.amount = e.target.value; payFail(''); renderDiff(); });
el('payRef').addEventListener('input', e => { pay.ref = e.target.value; payFail(''); });
el('payOther').addEventListener('input', e => { pay.other = e.target.value; payFail(''); });
el('payClear').addEventListener('click', e => { e.preventDefault(); pay.amount = ''; el('payAmount').value = ''; window.PaymentReceipt?.invalidate(); renderDiff(); });
el('payExact').addEventListener('click', () => { pay.amount = dueNow().toFixed(2); el('payAmount').value = pay.amount; window.PaymentReceipt?.invalidate(); payFail(''); renderDiff(); });

function openPay() {
  window.PaymentReceipt?.reset();
  el('error').classList.add('d-none');
  if (!cart.length) return;
  pay = { lines: [], method: 'cash', amount: '', ref: '', other: '' };
  el('payAmount').value = ''; el('payRef').value = ''; el('payOther').value = '';
  payFail(''); renderPay(); renderDiff();
  bootstrap.Modal.getOrCreateInstance(el('payModal')).show();
}

function startCharge() { if (!cart.length) return; if (hasManualDiscount()) showReview(); else openPay(); }
el('charge').addEventListener('click', startCharge);

function validateEntry() {
  const amt = parseFloat(pay.amount) || 0;
  if (amt <= 0) return 'Enter the amount received.';
  if (pay.method === 'other' && !pay.other.trim()) return 'Please specify the payment type for "Other".';
  if (REF_METHODS.includes(pay.method)) {
    const ref = pay.ref.trim();
    if (!/^[A-Za-z0-9][A-Za-z0-9._\/-]{5,39}$/.test(ref.replace(/\s+/g,''))) return 'Enter the full payment reference (6–40 letters, digits, or reference separators).';
    const type = pay.other.trim().toLowerCase();
    if (pay.lines.some(l => l.method === pay.method && l.ref.replace(/[^a-z0-9]/gi,'').toUpperCase() === ref.replace(/[^a-z0-9]/gi,'').toUpperCase() && (l.other || '').toLowerCase() === type)) return 'That reference number is already added to this sale.';
  }
  if (pay.method !== 'cash') { const error = window.PaymentReceipt ? window.PaymentReceipt.validate() : 'Receipt capture is loading. Please wait.'; if (error) return error; }
  if (pay.method !== 'cash' && amt > dueNow() + 0.009) return 'Only cash can have change. Enter the exact amount.';
  return null;
}

el('splitBtn').addEventListener('click', () => {
  const err = validateEntry();
  if (err) return payFail(err);
  const amt = r2(parseFloat(pay.amount));
  if (amt >= dueNow() - 0.009) return payFail('This amount covers the total. Press PROCEED.');
  pay.lines.push({ method: pay.method, amount: amt, ref: pay.ref.trim(), other: pay.other.trim(), ...(window.PaymentReceipt?.details() || {}) });
  window.PaymentReceipt?.reset();
  pay.amount = ''; pay.ref = ''; pay.other = '';
  el('payAmount').value = ''; el('payRef').value = ''; el('payOther').value = '';
  payFail(''); renderPay(); renderDiff();
});

el('proceed').addEventListener('click', async () => {
  payFail('');
  const t = totals();
  const lines = [...pay.lines];
  const amt = parseFloat(pay.amount) || 0;

  if (amt > 0 || lines.length === 0) {
    const err = validateEntry();
    if (err) return payFail(err);
    lines.push({ method: pay.method, amount: r2(amt), ref: pay.ref.trim(), other: pay.other.trim(), ...(window.PaymentReceipt?.details() || {}) });
  }

  const paid = r2(lines.reduce((s, l) => s + l.amount, 0));
  if (paid + 0.009 < t.total) return payFail('Payment received is less than the amount payable.');

  if (el('proceed').disabled) return;
  checkoutPending = true;
  el('payModal').inert = true;
  el('proceed').disabled = true;
  const proceedLabel = el('proceed').textContent;
  el('proceed').textContent = 'Saving…';

  const odValue = parseFloat(el('odValue').value) || 0;
  const payload = {
    client_uuid: uuid,
    items: cart.map(l => {
      const v = parseFloat(l.dvalue) || 0;
      return { product_id: l.id, quantity: l.qty, discount_type: v > 0 ? l.dtype : null, discount_value: v };
    }),
    order_discount_type: odValue > 0 ? el('odType').value : null,
    order_discount_value: odValue,
    payments: lines.map(l => ({ method: l.method, amount: l.amount, reference_no: l.ref || null, other_type: l.method === 'other' ? (l.other || null) : null, receipt_evidence_id:l.proofId || null, manually_verified:!!l.verified })),
  };


  // Now send the request in the background
  try {
    const res = await fetch(CHECKOUT_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    
    if (res.ok) {
        payload.items.forEach(item => {
            const product = PRODUCTS.find(p => p.id === item.product_id);
            if (product) product.p_quantity = Math.max(0, product.p_quantity - item.quantity);
        });
        clearSale();
        renderGrid();
        checkoutPending = false;
        bootstrap.Modal.getOrCreateInstance(el('payModal')).hide();
        printSilently(data.receipt_url);
        appAlert('Sale complete! Receipt is printing.', 'Success');
    } else {
        payFail(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Error saving sale.'));
    }
  } catch (err) {
    payFail('Could not confirm the sale. Your cart is still here. Retry without changing it to avoid a duplicate sale.');
  }
  checkoutPending = false;
  el('payModal').inert = false;
  el('proceed').disabled = false;
  el('proceed').textContent = proceedLabel;
});

function printSilently(url) {
    const iframe = document.createElement('iframe');
    iframe.style.position = 'absolute';
    iframe.style.width = '0px';
    iframe.style.height = '0px';
    iframe.style.border = 'none';
    iframe.src = url;
    document.body.appendChild(iframe);
    iframe.onload = function() {
        setTimeout(() => {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
            setTimeout(() => document.body.removeChild(iframe), 2000);
        }, 300); 
    };
}

let searchTimer;
el('search').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(renderGrid, 100); });
el('search').addEventListener('keydown', e => {
  if (e.key !== 'Enter') return;
  e.preventDefault();
  const q = e.target.value.trim().toLowerCase();
  if (!q) return;
  const exactMatch = PRODUCTS.find(p => (p.barcode || '').toLowerCase() === q || (p.sku || '').toLowerCase() === q);
  const list = exactMatch ? [exactMatch] : filtered();
  if (list.length === 1) { addById(list[0].id); e.target.value = ''; renderGrid(); }
});

let scanNoteTimer = null;
function showScanNote(msg, ok) {
  const n = el('scanNote');
  n.textContent = msg;
  n.className = 'small mb-2 fw-bold ' + (ok ? 'text-success' : 'text-danger');
  clearTimeout(scanNoteTimer);
  scanNoteTimer = setTimeout(() => { n.textContent = ''; }, 4000);
}

function addByScan(raw) {
  const q = String(raw).trim().toLowerCase();
  const p = PRODUCTS.find(x => (x.barcode || '').toLowerCase() === q || (x.sku || '').toLowerCase() === q);
  if (!p) { showScanNote('No product found for "' + raw + '".', false); }
  else if (p.p_quantity < 1) { showScanNote(p.p_name + ' is out of stock.', false); }
  else {
    const inCart = cart.find(l => l.id === p.id);
    if (inCart && inCart.qty >= p.p_quantity) { showScanNote('Only ' + p.p_quantity + ' of ' + p.p_name + ' in stock.', false); }
    else { addById(p.id); showScanNote('Added: ' + p.p_name, true); }
  }
  el('search').focus();
}

el('scanBtn').addEventListener('click', () => { InvenScan.open('Scan the item QR code', addByScan); });

function clearSale() {
  window.PaymentReceipt?.reset();
  cart = []; uuid = makeUuid();
  el('odType').value = 'fixed'; el('odValue').value = '';
  el('error').classList.add('d-none');
  renderCart();
}

el('newSale').addEventListener('click', () => {
  if (cart.length) { appConfirm('Clear the current sale? All items will be removed.', clearSale, { title: 'Start a new sale?', ok: 'Clear sale' }); }
  else { clearSale(); }
});

window.POSReceiptBridge = {
  method: () => pay.method, otherType: () => pay.other.trim(), pending: () => checkoutPending,
  lines: () => pay.lines,
  apply: ({reference,amount}) => {
    if (reference) { el('payRef').value = reference; el('payRef').dispatchEvent(new Event('input', {bubbles:true})); }
    if (amount) { el('payAmount').value = amount; el('payAmount').dispatchEvent(new Event('input', {bubbles:true})); }
  }
};
renderChips(); renderGrid(); renderCart();
</script>
@vite('resources/js/payment-receipt.js')
@endsection
