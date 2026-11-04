@extends('layouts.bootstrap')
@section('title', 'Point of Sale')

@section('content')
<style>
    .product-card { cursor: pointer; transition: box-shadow .15s; }
    .product-card:hover { box-shadow: 0 2px 10px rgba(0,0,0,.15); }
    .product-card .ph { height: 110px; background: #E7E2D8; display: flex; align-items: center;
                        justify-content: center; font-size: 2rem; color: #8a8173; }
    .bill-btn { background: #B5483F; color: #fff; font-size: 1.4rem; padding: .8rem 0; border: 0; }
    .bill-btn:hover { background: #9c3c34; color: #fff; }
    .disc-bar { background: #e8f5ec; color: #146c43; }
</style>

@php
    $presets = \App\Models\DiscountPreset::where('is_active', true)->orderByDesc('id')->get();

    // Shop QR codes shown in the payment window. Save the images as:
    // public/images/pay-qr/gcash.png, maya.png, bank_transfer.png (optional)
    $payQr = collect(['gcash', 'maya', 'bank_transfer'])
        ->mapWithKeys(function ($m) {
            $file = public_path("images/pay-qr/$m.png");
            return [$m => file_exists($file) ? asset("images/pay-qr/$m.png") . '?v=' . filemtime($file) : null];
        })
        ->filter()
        ->all();
@endphp

<div class="mb-3">
    <div class="text-uppercase small text-muted">Checkout</div>
    <h2 class="mb-0">Point of sale</h2>
</div>

<div class="row g-3">
    <!-- Products -->
    <div class="col-lg-7">
        <div class="card"><div class="card-body">
            <div class="input-group input-group-lg mb-1">
                <input id="search" class="form-control" autofocus
                       placeholder="Search by name or SKU, or tap the QR button to scan">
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
        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div><h5 class="mb-0">Current sale</h5><small class="text-muted" id="count">0 items</small></div>
                <button class="btn btn-sm btn-outline-dark" id="newSale">NEW SALE</button>
            </div>

            <div id="cart" style="max-height:340px;overflow-y:auto"></div>
            <hr>

            <div class="d-flex justify-content-between"><span>Subtotal</span><strong id="subtotal">0.00</strong></div>
            <button type="button" class="btn btn-outline-success btn-sm w-100 my-2" id="odToggle">Add order discount</button>
            <input type="hidden" id="odType" value="fixed">
            <input type="hidden" id="odValue" value="">
            <div id="odRow" class="d-none">
                <div class="d-flex justify-content-between text-success fw-semibold mt-1">
                    <span id="odLabel">Order discount</span><span id="odAmount">0.00</span>
                </div>
            </div>

            <div class="d-flex justify-content-between small text-muted mt-2">
                <span>VATable sales</span><span id="vatable">0.00</span>
            </div>
            <div class="d-flex justify-content-between small text-muted">
                <span id="vatLabel">VAT</span><span id="vatAmount">0.00</span>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-2">
                <span class="fs-5">Total</span><strong class="fs-2" id="total">0.00</strong>
            </div>

            <div id="saveBox" class="d-none">
                <div class="alert alert-success d-flex justify-content-between align-items-center py-2 px-3 mt-2 mb-0">
                    <span>You save</span><strong id="saveAmt">₱0.00</strong>
                </div>
            </div>

            <div id="error" class="alert alert-danger mt-3 d-none"></div>
            <button id="charge" class="btn btn-danger btn-lg w-100 mt-3" disabled>Charge ₱0.00</button>
        </div></div>
    </div>
</div>

<!-- Discount window -->
<div class="modal fade" id="discModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0" id="discTitle">Discount</h5>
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
                    <input id="discValue" type="number" min="0" step="0.01" class="form-control text-center" placeholder="0.00">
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
                        <div class="col-12 text-muted small">
                            No shortcuts yet. Type a discount value above.
                            @role('admin')
                                To add quick buttons, press <strong>Manage shortcuts</strong>.
                            @endrole
                        </div>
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

<!-- Review window (shown before payment when the sale has a discount) -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0">Review the sale</h5>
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
                <button type="button" class="btn btn-danger btn-lg flex-fill" id="reviewGo">Continue to payment</button>
            </div>
        </div>
    </div>
</div>

<!-- Payment window -->
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title">Payment</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <div class="text-center mb-2">
                <div class="small fw-bold">Amount Payable</div>
                <div class="display-5" style="color:#B5483F" id="payDue">₱0.00</div>
            </div>

            <div id="payLines" class="mb-2"></div>
            <div id="methodBar" class="d-flex flex-wrap gap-1 mb-2"></div>

            <label class="small fw-bold">Amount received</label>
            <input id="payAmount" type="number" min="0" step="0.01"
                   class="form-control form-control-lg text-center" placeholder="₱0.00">
            <div class="d-flex justify-content-between small mt-1">
                <span class="text-muted">Type or tap the amount tendered</span>
                <a href="#" id="payClear">Clear</a>
            </div>

            <div id="refBox" class="mt-3 d-none">
                <div id="qrBox" class="text-center mb-3 d-none">
                    <img id="qrImg" alt="Shop QR code" class="border rounded" style="max-width:220px;width:100%">
                    <div class="small text-muted mt-1">The customer scans this to pay the shop</div>
                </div>
                <div id="otherBox" class="mb-3 d-none">
                    <label class="small fw-bold">Payment type</label>
                    <input id="payOther" type="text" maxlength="40" autocomplete="off"
                           class="form-control form-control-lg text-center" placeholder="Example: PayPal, Coins.ph">
                </div>
                <label class="small fw-bold" id="refLabel">Reference number</label>
                <input id="payRef" type="text" class="form-control form-control-lg text-center" autocomplete="off">
                <div class="small text-muted mt-1" id="refHelp"></div>
            </div>

            <div id="bills" class="row g-2 mt-1"></div>
            <button type="button" id="payExact" class="btn bill-btn w-100 mt-2">EXACT AMOUNT</button>

            <div class="d-flex justify-content-between mt-3 fs-5">
                <span id="payLabel">Remaining</span><strong id="payDiff">₱0.00</strong>
            </div>
            <div id="payError" class="text-danger small mt-2"></div>
        </div>
        <div class="modal-footer d-flex">
            <button type="button" id="splitBtn" class="btn btn-outline-secondary">Add split payment</button>
            <button type="button" id="proceed" class="btn btn-danger btn-lg flex-fill">PROCEED</button>
        </div>
    </div></div>
</div>

<!-- Void confirmation -->
<div class="modal fade" id="voidModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title">Void this item?</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <p>Remove <strong id="voidName"></strong> from the sale? The void will be recorded for admin review.</p>
            <input id="voidReason" class="form-control" placeholder="Reason (optional)">
            <div id="voidError" class="text-danger small mt-2"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button id="voidConfirm" class="btn btn-danger">Confirm void</button>
        </div>
    </div></div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';
const CHECKOUT_URL = '{{ route('pos.checkout') }}';
const VOID_URL = '{{ route('pos.void') }}';
const PRODUCTS = @json($products);

// Event prices running today (set in Manage > Events). The server uses the same prices at checkout.
const EVENT_PRICES = @json(app(\App\Services\PricingService::class)->priceMap());
PRODUCTS.forEach(p => {
  const e = EVENT_PRICES[p.id];
  if (e) { p.regular_price = p.selling_price; p.selling_price = e.price; p.event = e.name; }
});
const CATEGORIES = @json($categories);
const VAT_RATE = {{ (float) config('vat.rate', 12) }};
const VAT_INCLUSIVE = {{ config('vat.inclusive', true) ? 'true' : 'false' }};
const MAX_PERCENT = 100; // keep the same as MAX_PERCENT in CheckoutRequest.php
const METHODS = { cash: 'Cash', gcash: 'G-Cash', maya: 'Maya', bank_transfer: 'Bank transfer', card: 'Card', other: 'Other' };
const BILLS = [10, 20, 50, 100, 200, 300, 400, 500, 1000];

// These methods need the last 6 digits of the reference number (same rule as PaymentRules.php)
const REF_METHODS = ['gcash', 'maya', 'bank_transfer', 'other'];
const PAY_QR = @json($payQr);

const el = id => document.getElementById(id);
const r2 = n => Math.round(n * 100) / 100;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

let cart = [];
let activeCat = null;
let voidIndex = null;
let uuid = makeUuid();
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

// Item discount is PER UNIT (2 jeans with 50 off = 100 off)
function lineTotal(l) {
  const unit = l.price - discountOf(l.dtype, l.dvalue, l.price);
  return r2(unit * l.qty);
}

function cartSubtotal() {
  return r2(cart.reduce((s, l) => s + lineTotal(l), 0));
}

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

/* How much the customer saves: item discounts + event prices + order discount */
function itemSaved(l) { return r2(discountOf(l.dtype, l.dvalue, l.price) * l.qty); }
function eventSaved(l) { return r2(Math.max(0, (l.regular || l.price) - l.price) * l.qty); }
function totalSaved(t) {
  return r2(cart.reduce((s, l) => s + itemSaved(l) + eventSaved(l), 0) + t.od);
}
function hasManualDiscount() {
  return cart.some(l => discountOf(l.dtype, l.dvalue, l.price) > 0) || totals().od > 0;
}

/* Keeps a typed discount inside its limit. Returns [value, warningText]. */
function limitDiscount(type, raw, maxAmount) {
  let v = parseFloat(raw);
  if (isNaN(v) || v <= 0) return [raw, ''];
  if (type === 'percent' && v > MAX_PERCENT) {
    return [String(MAX_PERCENT), 'Discount cannot go above ' + MAX_PERCENT + '%.'];
  }
  if (type === 'fixed' && v > maxAmount) {
    return [maxAmount.toFixed(2), 'Discount cannot be more than ₱' + maxAmount.toFixed(2) + '.'];
  }
  return [raw, ''];
}

/* ---------- Products ---------- */
function filtered() {
  const q = el('search').value.trim().toLowerCase();
  return PRODUCTS.filter(p =>
    (!activeCat || p.category_id === activeCat) &&
    (!q || [p.p_name, p.sku, p.barcode].some(v => (v || '').toLowerCase().includes(q))));
}

function renderChips() {
  const chip = (id, label) =>
    `<button class="btn btn-sm rounded-pill ${activeCat === id ? 'btn-danger' : 'btn-outline-secondary'}"
             onclick="setCat(${id === null ? 'null' : id})">${esc(label)}</button>`;
  el('chips').innerHTML = chip(null, 'All') + CATEGORIES.map(c => chip(c.id, c.category_name)).join('');
}

function setCat(id) { activeCat = id; renderChips(); renderGrid(); }

function renderGrid() {
  const list = filtered();
  el('grid').innerHTML = list.length ? list.map(p => `
    <div class="col-6 col-md-4">
      <div class="product-card card h-100 ${p.p_quantity < 1 ? 'opacity-50' : ''}" onclick="addById(${p.id})">
        ${p.image_url
          ? `<img src="${esc(p.image_url)}" class="card-img-top" style="height:110px;object-fit:cover" alt="">`
          : `<div class="ph">${esc(p.p_name.charAt(0).toUpperCase())}</div>`}
        <div class="card-body p-2">
          <div class="fw-semibold small">${esc(p.p_name)}</div>
          ${p.event ? `<span class="badge bg-danger mb-1">${esc(p.event)}</span>` : ''}
          <div class="text-muted small">${p.p_quantity} in stock</div>
          <div class="d-flex justify-content-between align-items-center">
            <span>${p.event ? `<s class="text-muted small">₱${p.regular_price.toFixed(2)}</s> ` : ''}<strong>₱${p.selling_price.toFixed(2)}</strong></span>
            <span class="btn btn-sm btn-outline-danger">+</span>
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
  if (found) { found.qty = Math.min(found.qty + 1, p.p_quantity); }
  else {
    cart.push({
      id: p.id, name: p.p_name, price: p.selling_price,
      regular: p.regular_price ?? p.selling_price, event: p.event || null,
      stock: p.p_quantity, qty: 1, dtype: 'fixed', dvalue: '',
    });
  }
  renderCart();
}

/* ---------- Cart ---------- */
function renderCart() {
  el('count').textContent = cart.reduce((s, l) => s + l.qty, 0) + ' items';
  el('cart').innerHTML = cart.length ? cart.map((l, i) => {
    const d = discountOf(l.dtype, l.dvalue, l.price);
    const how = l.dtype === 'percent' ? ' (' + (parseFloat(l.dvalue) || 0) + '%)' : '';
    const gross = r2(l.price * l.qty);
    return `
    <div class="border rounded p-2 mb-2">
      <div class="d-flex justify-content-between">
        <div>
          <div class="fw-semibold">${esc(l.name)}${l.event ? ` <span class="badge bg-danger">${esc(l.event)}</span>` : ''}</div>
          <div class="text-muted small">${l.event ? `<s>₱${l.regular.toFixed(2)}</s> ` : ''}₱${l.price.toFixed(2)} each</div>
        </div>
        <div class="text-end">
          ${d > 0 ? `<div class="small text-muted"><s>₱${gross.toFixed(2)}</s></div>` : ''}
          <div class="fw-semibold" id="lt${i}">₱${lineTotal(l).toFixed(2)}</div>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 mt-2">
        <button class="btn btn-sm btn-outline-secondary" onclick="changeQty(${i},-1)">−</button>
        <span>${l.qty}</span>
        <button class="btn btn-sm btn-outline-secondary" onclick="changeQty(${i},1)">+</button>
        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" onclick="openVoid(${i})">Void</button>
        <button type="button" class="btn btn-sm ${d > 0 ? 'btn-success' : 'btn-outline-success'}" onclick="openDisc('item',${i})">${d > 0 ? 'Edit discount' : '% Discount'}</button>
      </div>
      ${d > 0 ? `
      <div class="disc-bar rounded px-2 py-1 mt-2 small d-flex justify-content-between align-items-center">
        <span><strong>Discount −₱${d.toFixed(2)} each</strong>${how} · saves ₱${(d * l.qty).toFixed(2)}</span>
        <a href="#" class="text-danger" onclick="clearItemDisc(${i});return false">Remove</a>
      </div>` : ''}
    </div>`;
  }).join('') : '<p class="text-muted mb-0">No items yet. Tap a product to add it.</p>';
  update();
}

function clearItemDisc(i) {
  cart[i].dtype = 'fixed';
  cart[i].dvalue = '';
  renderCart();
}

function changeQty(i, d) {
  const l = cart[i];
  l.qty = Math.min(l.stock, Math.max(1, l.qty + d));
  renderCart();
}

function update() {
  // Keep the order discount inside the sale total, even after items are removed
  const [odFixed] = limitDiscount(el('odType').value, el('odValue').value, cartSubtotal());
  if (odFixed !== el('odValue').value) el('odValue').value = odFixed;

  cart.forEach((l, i) => { const c = el('lt' + i); if (c) c.textContent = '₱' + lineTotal(l).toFixed(2); });
  const t = totals();
  el('subtotal').textContent = t.subtotal.toFixed(2);

  el('odRow').classList.toggle('d-none', !(t.od > 0));
  el('odAmount').textContent = '−₱' + t.od.toFixed(2);
  el('odLabel').textContent = 'Order discount' + (el('odType').value === 'percent' ? ' (' + (parseFloat(el('odValue').value) || 0) + '%)' : '');
  el('odToggle').textContent = t.od > 0 ? 'Edit order discount' : 'Add order discount';
  el('odToggle').className = 'btn btn-sm w-100 my-2 ' + (t.od > 0 ? 'btn-success' : 'btn-outline-success');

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

/* ---------- Discount window ---------- */
function discMax() {
  return disc.mode === 'item' ? cart[disc.index].price : cartSubtotal();
}

function setDiscType(type) {
  disc.type = type;
  el('discFix').className = 'btn ' + (type === 'fixed' ? 'btn-dark' : 'btn-outline-dark');
  el('discPct').className = 'btn ' + (type === 'percent' ? 'btn-dark' : 'btn-outline-dark');
  el('discPre').classList.toggle('d-none', type !== 'fixed');
  el('discSuf').classList.toggle('d-none', type !== 'percent');
  el('discValue').placeholder = type === 'fixed' ? '0.00' : '0';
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

  el('discValue').value = value;
  setDiscType(type);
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

el('discRemove').addEventListener('click', () => {
  el('discValue').value = '';
  el('discConfirm').click();
});

el('odToggle').addEventListener('click', e => { e.preventDefault(); openDisc('order'); });

/* ---------- Void ---------- */
function openVoid(i) {
  voidIndex = i;
  el('voidName').textContent = cart[i].name;
  el('voidReason').value = '';
  el('voidError').textContent = '';
  bootstrap.Modal.getOrCreateInstance(el('voidModal')).show();
}

el('voidConfirm').addEventListener('click', async () => {
  const l = cart[voidIndex];
  if (!l) return;
  el('voidConfirm').disabled = true;
  try {
    const res = await fetch(VOID_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify({ product_id: l.id, quantity: l.qty, amount: lineTotal(l), reason: el('voidReason').value || null }),
    });
    if (!res.ok) throw new Error();
    cart.splice(voidIndex, 1);
    bootstrap.Modal.getOrCreateInstance(el('voidModal')).hide();
    renderCart();
  } catch (e) {
    el('voidError').textContent = 'Could not record the void. Try again.';
  }
  el('voidConfirm').disabled = false;
});

/* ---------- Review window ---------- */
function showReview() {
  const t = totals();

  el('reviewLines').innerHTML = cart.map(l => {
    const d = discountOf(l.dtype, l.dvalue, l.price);
    const gross = r2(l.price * l.qty);
    return `
    <div class="d-flex justify-content-between border-bottom py-2">
      <div>
        <div class="fw-semibold">${esc(l.name)} <span class="text-muted">× ${l.qty}</span></div>
        <div class="small text-muted">${l.event ? `<s>₱${l.regular.toFixed(2)}</s> ` : ''}₱${l.price.toFixed(2)} each</div>
        ${d > 0 ? `<div class="small text-success fw-semibold">Discount −₱${d.toFixed(2)} each (−₱${(d * l.qty).toFixed(2)} total)</div>` : ''}
      </div>
      <div class="text-end">
        ${d > 0 ? `<div class="small text-muted"><s>₱${gross.toFixed(2)}</s></div>` : ''}
        <strong>₱${lineTotal(l).toFixed(2)}</strong>
      </div>
    </div>`;
  }).join('');

  let html = `<div class="d-flex justify-content-between"><span>Subtotal</span><strong>₱${t.subtotal.toFixed(2)}</strong></div>`;
  if (t.od > 0) {
    html += `<div class="d-flex justify-content-between text-success fw-semibold"><span>${esc(el('odLabel').textContent)}</span><span>−₱${t.od.toFixed(2)}</span></div>`;
  }
  const saved = totalSaved(t);
  if (saved > 0) {
    html += `<div class="alert alert-success d-flex justify-content-between py-2 px-3 my-2"><span>Customer saves</span><strong>₱${saved.toFixed(2)}</strong></div>`;
  }
  html += `<div class="d-flex justify-content-between align-items-center mt-2"><span class="fs-5">Total to pay</span><strong class="fs-2">₱${t.total.toFixed(2)}</strong></div>`;
  el('reviewTotals').innerHTML = html;

  bootstrap.Modal.getOrCreateInstance(el('reviewModal')).show();
}

el('reviewGo').addEventListener('click', () => {
  const m = el('reviewModal');
  m.addEventListener('hidden.bs.modal', openPay, { once: true });
  bootstrap.Modal.getOrCreateInstance(m).hide();
});

/* ---------- Payment window ---------- */
function dueNow() {
  const paidLines = pay.lines.reduce((s, l) => s + l.amount, 0);
  return r2(Math.max(0, totals().total - paidLines));
}

function payFail(msg) { el('payError').textContent = msg; }

function renderPay() {
  el('payDue').textContent = '₱' + dueNow().toFixed(2);

  el('payLines').innerHTML = pay.lines.map((l, i) => `
    <div class="d-flex justify-content-between small border-bottom py-1">
      <span>${METHODS[l.method]}${l.method === 'other' && l.other ? ': ' + esc(l.other) : ''}${l.ref ? ' (' + esc(l.ref) + ')' : ''}</span>
      <span>₱${l.amount.toFixed(2)} <a href="#" class="text-danger ms-2" onclick="removeLine(${i});return false">x</a></span>
    </div>`).join('');

  el('methodBar').innerHTML = Object.entries(METHODS).map(([v, label]) =>
    `<button type="button" class="btn btn-sm ${pay.method === v ? 'btn-danger' : 'btn-outline-secondary'}"
             onclick="setPayMethod('${v}')">${label}</button>`).join('');

  el('bills').style.display = pay.method === 'cash' ? '' : 'none';
  el('refBox').classList.toggle('d-none', pay.method === 'cash');

  // Shop QR code (only if the image exists in public/images/pay-qr)
  const qr = PAY_QR[pay.method];
  el('qrBox').classList.toggle('d-none', !qr);
  if (qr) el('qrImg').src = qr;

  // Reference field: 6 digits for e-payments (including Other), free text for the rest
  const isRef = REF_METHODS.includes(pay.method);
  el('otherBox').classList.toggle('d-none', pay.method !== 'other');
  const pr = el('payRef');
  pr.inputMode = isRef ? 'numeric' : 'text';
  pr.maxLength = isRef ? 6 : 60;
  pr.placeholder = isRef ? '000000' : 'Approval code (optional)';
  el('refLabel').textContent = isRef ? 'Last 6 digits of the reference number' : 'Approval code';
  el('refHelp').textContent = isRef
    ? "Open the payment receipt on the customer's phone and type the last 6 digits of the reference number."
    : '';
}

function renderDiff() {
  const diff = r2(dueNow() - (parseFloat(pay.amount) || 0));
  el('payDiff').textContent = '₱' + Math.abs(diff).toFixed(2);
  el('payLabel').textContent = diff > 0 ? 'Remaining' : 'Change';
}

function setPayMethod(m) {
  pay.method = m;
  pay.ref = '';
  pay.other = '';
  el('payRef').value = '';
  el('payOther').value = '';
  pay.amount = m === 'cash' ? '' : (dueNow() > 0 ? dueNow().toFixed(2) : '');
  el('payAmount').value = pay.amount;
  payFail('');
  renderPay();
  renderDiff();
  if (m !== 'cash') setTimeout(() => el(m === 'other' ? 'payOther' : 'payRef').focus(), 60);
}

// A bill shortcut REPLACES the amount (it no longer adds to it)
function addBill(b) {
  pay.amount = r2(b).toFixed(2);
  el('payAmount').value = pay.amount;
  payFail('');
  renderDiff();
}

function removeLine(i) { pay.lines.splice(i, 1); renderPay(); renderDiff(); }

el('bills').innerHTML = BILLS.map(b =>
  `<div class="col-4"><button type="button" class="bill-btn w-100" onclick="addBill(${b})">${b}</button></div>`).join('');

el('payAmount').addEventListener('input', e => { pay.amount = e.target.value; payFail(''); renderDiff(); });
el('payRef').addEventListener('input', e => {
  if (REF_METHODS.includes(pay.method)) e.target.value = e.target.value.replace(/\D/g, '').slice(0, 6);
  pay.ref = e.target.value;
  payFail('');
});
el('payOther').addEventListener('input', e => { pay.other = e.target.value; payFail(''); });
el('payClear').addEventListener('click', e => {
  e.preventDefault();
  pay.amount = '';
  el('payAmount').value = '';
  renderDiff();
});
el('payExact').addEventListener('click', () => {
  pay.amount = dueNow().toFixed(2);
  el('payAmount').value = pay.amount;
  payFail('');
  renderDiff();
});

function openPay() {
  el('error').classList.add('d-none');
  if (!cart.length) return;
  pay = { lines: [], method: 'cash', amount: '', ref: '', other: '' };
  el('payAmount').value = '';
  el('payRef').value = '';
  el('payOther').value = '';
  payFail('');
  renderPay();
  renderDiff();
  bootstrap.Modal.getOrCreateInstance(el('payModal')).show();
}

// Charge: sales with a manual discount are reviewed first. Normal sales go straight to payment.
function startCharge() {
  if (!cart.length) return;
  if (hasManualDiscount()) showReview(); else openPay();
}
el('charge').addEventListener('click', startCharge);

function validateEntry() {
  const amt = parseFloat(pay.amount) || 0;
  if (amt <= 0) return 'Enter the amount received.';
  if (pay.method === 'other' && !pay.other.trim()) return 'Please specify the payment type for "Other".';
  if (REF_METHODS.includes(pay.method)) {
    const ref = pay.ref.trim();
    if (!/^\d{6}$/.test(ref)) return 'Enter the last 6 digits of the reference number.';
    const type = pay.other.trim().toLowerCase();
    if (pay.lines.some(l => l.method === pay.method && l.ref === ref && (l.other || '').toLowerCase() === type)) {
      return 'That reference number is already added to this sale.';
    }
  }
  if (pay.method !== 'cash' && amt > dueNow() + 0.009) return 'Only cash can have change. Enter the exact amount.';
  return null;
}

el('splitBtn').addEventListener('click', () => {
  const err = validateEntry();
  if (err) return payFail(err);
  const amt = r2(parseFloat(pay.amount));
  if (amt >= dueNow() - 0.009) return payFail('This amount covers the total. Press PROCEED.');
  pay.lines.push({ method: pay.method, amount: amt, ref: pay.ref.trim(), other: pay.other.trim() });
  pay.amount = '';
  pay.ref = '';
  pay.other = '';
  el('payAmount').value = '';
  el('payRef').value = '';
  el('payOther').value = '';
  payFail('');
  renderPay();
  renderDiff();
});

el('proceed').addEventListener('click', async () => {
  payFail('');
  const t = totals();
  const lines = [...pay.lines];
  const amt = parseFloat(pay.amount) || 0;

  if (amt > 0 || lines.length === 0) {
    const err = validateEntry();
    if (err) return payFail(err);
    lines.push({ method: pay.method, amount: r2(amt), ref: pay.ref.trim(), other: pay.other.trim() });
  }

  const paid = r2(lines.reduce((s, l) => s + l.amount, 0));
  if (paid + 0.009 < t.total) return payFail('Payment received is less than the amount payable.');

  el('proceed').disabled = true;
  const odValue = parseFloat(el('odValue').value) || 0;
  const payload = {
    client_uuid: uuid,
    items: cart.map(l => {
      const v = parseFloat(l.dvalue) || 0;
      return { product_id: l.id, quantity: l.qty, discount_type: v > 0 ? l.dtype : null, discount_value: v };
    }),
    order_discount_type: odValue > 0 ? el('odType').value : null,
    order_discount_value: odValue,
    payments: lines.map(l => ({ method: l.method, amount: l.amount, reference_no: l.ref || null, other_type: l.method === 'other' ? (l.other || null) : null })),
  };

  try {
    const res = await fetch(CHECKOUT_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (res.ok) { window.location = data.receipt_url; return; }
    payFail(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Something went wrong.'));
  } catch (err) {
    payFail('Network error. Try again.');
  }
  el('proceed').disabled = false;
});

/* ---------- Search and scanner ---------- */
el('search').addEventListener('input', renderGrid);
el('search').addEventListener('keydown', e => {
  if (e.key !== 'Enter') return;
  e.preventDefault();
  const q = e.target.value.trim().toLowerCase();
  if (!q) return;
  const exactMatch = PRODUCTS.find(p => (p.barcode || '').toLowerCase() === q || (p.sku || '').toLowerCase() === q);
  const list = exactMatch ? [exactMatch] : filtered();
  if (list.length === 1) { addById(list[0].id); e.target.value = ''; renderGrid(); }
});

/* ---------- Camera scan ---------- */
let scanNoteTimer = null;
function showScanNote(msg, ok) {
  const n = el('scanNote');
  n.textContent = msg;
  n.className = 'small mb-2 ' + (ok ? 'text-success' : 'text-danger');
  clearTimeout(scanNoteTimer);
  scanNoteTimer = setTimeout(() => { n.textContent = ''; }, 4000);
}

function addByScan(raw) {
  const q = String(raw).trim().toLowerCase();
  const p = PRODUCTS.find(x => (x.barcode || '').toLowerCase() === q || (x.sku || '').toLowerCase() === q);

  if (!p) {
    showScanNote('No product found for the code "' + raw + '".', false);
  } else if (p.p_quantity < 1) {
    showScanNote(p.p_name + ' is out of stock.', false);
  } else {
    const inCart = cart.find(l => l.id === p.id);
    if (inCart && inCart.qty >= p.p_quantity) {
      showScanNote('Only ' + p.p_quantity + ' of ' + p.p_name + ' in stock.', false);
    } else {
      addById(p.id);
      showScanNote('Added: ' + p.p_name, true);
    }
  }
  el('search').focus(); // so a USB scanner keeps working
}

el('scanBtn').addEventListener('click', () => {
  InvenScan.open('Scan the item QR code', addByScan);
});

/* ---------- New sale ---------- */
function clearSale() {
  cart = [];
  uuid = makeUuid();
  el('odType').value = 'fixed';
  el('odValue').value = '';
  el('error').classList.add('d-none');
  renderCart();
}

el('newSale').addEventListener('click', () => {
  if (cart.length) {
    appConfirm('Clear the current sale? All items will be removed.', clearSale, { title: 'Start a new sale?', ok: 'Clear sale' });
  } else {
    clearSale();
  }
});

renderChips();
renderGrid();
renderCart();
</script>
@endsection