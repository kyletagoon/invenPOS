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
</style>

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
            <a href="#" class="small" id="odToggle">Add order discount</a>
            <div id="odBox" class="my-2 d-none">
                <div class="input-group input-group-sm">
                    <select id="odType" class="form-select" style="max-width:120px">
                        <option value="fixed">₱ Peso</option>
                        <option value="percent">% Percent</option>
                    </select>
                    <span class="input-group-text" id="odPre">₱</span>
                    <input id="odValue" type="number" min="0" step="0.01" class="form-control" placeholder="0.00">
                    <span class="input-group-text d-none" id="odSuf">%</span>
                </div>
                <div id="odWarn" class="text-danger small d-none"></div>
            </div>
            <div class="d-flex justify-content-between small text-muted"><span>Discount</span><span id="odAmount">0.00</span></div>

            <div class="d-flex justify-content-between small text-muted mt-2">
                <span>VATable sales</span><span id="vatable">0.00</span>
            </div>
            <div class="d-flex justify-content-between small text-muted">
                <span id="vatLabel">VAT</span><span id="vatAmount">0.00</span>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-2">
                <span class="fs-5">Total</span><strong class="fs-2" id="total">0.00</strong>
            </div>

            <div id="error" class="alert alert-danger mt-3 d-none"></div>
            <button id="charge" class="btn btn-danger btn-lg w-100 mt-3" disabled>Charge ₱0.00</button>
        </div></div>
    </div>
</div>

<!-- Payment window -->
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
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

            <div id="refBox" class="mt-2 d-none">
                <input id="payRef" type="text" class="form-control">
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
const CATEGORIES = @json($categories);
const VAT_RATE = {{ (float) config('vat.rate', 12) }};
const VAT_INCLUSIVE = {{ config('vat.inclusive', true) ? 'true' : 'false' }};
const MAX_PERCENT = 100; // keep the same as MAX_PERCENT in CheckoutRequest.php
const METHODS = { cash: 'Cash', gcash: 'G-Cash', maya: 'Maya', bank_transfer: 'Bank transfer', card: 'Card', other: 'Other' };
const BILLS = [10, 20, 50, 100, 200, 300, 400, 500, 1000];

const el = id => document.getElementById(id);
const r2 = n => Math.round(n * 100) / 100;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

let cart = [];
let activeCat = null;
let voidIndex = null;
let uuid = makeUuid();
let pay = { lines: [], method: 'cash', amount: '', ref: '' };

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

function totals() {
  const subtotal = r2(cart.reduce((s, l) => s + lineTotal(l), 0));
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
          <div class="text-muted small">${p.p_quantity} in stock</div>
          <div class="d-flex justify-content-between align-items-center">
            <strong>₱${p.selling_price.toFixed(2)}</strong>
            <span class="btn btn-sm btn-outline-danger">+</span>
          </div>
        </div>
      </div>
    </div>`).join('') : '<p class="text-muted">No products found.</p>';
}

function addById(id) {
  const p = PRODUCTS.find(x => x.id === id);
  if (!p) return;
  if (p.p_quantity < 1) { alert(p.p_name + ' is out of stock.'); return; }
  const found = cart.find(l => l.id === id);
  if (found) { found.qty = Math.min(found.qty + 1, p.p_quantity); }
  else { cart.push({ id: p.id, name: p.p_name, price: p.selling_price, stock: p.p_quantity, qty: 1, dtype: 'fixed', dvalue: '', showDisc: false }); }
  renderCart();
}

/* ---------- Cart ---------- */
function renderCart() {
  el('count').textContent = cart.reduce((s, l) => s + l.qty, 0) + ' items';
  el('cart').innerHTML = cart.length ? cart.map((l, i) => `
    <div class="border rounded p-2 mb-2">
      <div class="d-flex justify-content-between">
        <div><div class="fw-semibold">${esc(l.name)}</div><div class="text-muted small">₱${l.price.toFixed(2)} each</div></div>
        <div class="text-end">
          <div class="fw-semibold" id="lt${i}">₱${lineTotal(l).toFixed(2)}</div>
          <a href="#" class="text-danger small" onclick="openVoid(${i});return false">Void</a>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 mt-2">
        <button class="btn btn-sm btn-outline-secondary" onclick="changeQty(${i},-1)">−</button>
        <span>${l.qty}</span>
        <button class="btn btn-sm btn-outline-secondary" onclick="changeQty(${i},1)">+</button>
        <a href="#" class="small ms-auto" onclick="toggleDisc(${i});return false">Discount</a>
      </div>
      ${l.showDisc ? `
      <div class="small text-muted mt-2">Discount per item</div>
      <div class="input-group input-group-sm">
        <select class="form-select" style="max-width:120px" onchange="setItemType(${i}, this.value)">
          <option value="fixed" ${l.dtype === 'fixed' ? 'selected' : ''}>₱ Peso</option>
          <option value="percent" ${l.dtype === 'percent' ? 'selected' : ''}>% Percent</option>
        </select>
        ${l.dtype === 'fixed' ? '<span class="input-group-text">₱</span>' : ''}
        <input id="di${i}" type="number" min="0" step="0.01" class="form-control" value="${esc(l.dvalue)}"
               placeholder="${l.dtype === 'fixed' ? '0.00' : '0'}"
               oninput="onItemDisc(${i}, this)">
        ${l.dtype === 'percent' ? '<span class="input-group-text">%</span>' : ''}
      </div>
      <div id="dw${i}" class="text-danger small d-none"></div>` : ''}
    </div>`).join('') : '<p class="text-muted mb-0">No items yet. Tap a product to add it.</p>';
  update();
}

function setItemType(i, type) {
  const l = cart[i];
  l.dtype = type;
  const [v] = limitDiscount(type, l.dvalue, l.price);
  l.dvalue = v;
  renderCart();
}

function onItemDisc(i, input) {
  const l = cart[i];
  const [v, warn] = limitDiscount(l.dtype, input.value, l.price);
  if (v !== input.value) input.value = v;
  l.dvalue = v;
  const w = el('dw' + i);
  if (w) { w.textContent = warn; w.classList.toggle('d-none', !warn); }
  update();
}

function changeQty(i, d) {
  const l = cart[i];
  l.qty = Math.min(l.stock, Math.max(1, l.qty + d));
  renderCart();
}

function toggleDisc(i) { cart[i].showDisc = !cart[i].showDisc; renderCart(); }

function update() {
  cart.forEach((l, i) => { const c = el('lt' + i); if (c) c.textContent = '₱' + lineTotal(l).toFixed(2); });
  const t = totals();
  el('subtotal').textContent = t.subtotal.toFixed(2);
  el('odAmount').textContent = t.od.toFixed(2);
  el('vatable').textContent = t.vatable.toFixed(2);
  el('vatLabel').textContent = 'VAT (' + VAT_RATE + '%)' + (VAT_INCLUSIVE ? ' included' : '');
  el('vatAmount').textContent = t.vat.toFixed(2);
  el('total').textContent = t.total.toFixed(2);
  el('charge').textContent = 'Charge ₱' + t.total.toFixed(2);
  el('charge').disabled = cart.length === 0;
}

function syncOd() {
  const fixed = el('odType').value === 'fixed';
  el('odPre').classList.toggle('d-none', !fixed);
  el('odSuf').classList.toggle('d-none', fixed);
  el('odValue').placeholder = fixed ? '0.00' : '0';
  onOdInput();
}

function onOdInput() {
  const subtotal = r2(cart.reduce((s, l) => s + lineTotal(l), 0));
  const input = el('odValue');
  const [v, warn] = limitDiscount(el('odType').value, input.value, subtotal);
  if (v !== input.value) input.value = v;
  el('odWarn').textContent = warn;
  el('odWarn').classList.toggle('d-none', !warn);
  update();
}

el('odToggle').addEventListener('click', e => { e.preventDefault(); el('odBox').classList.toggle('d-none'); });
el('odType').addEventListener('change', syncOd);
el('odValue').addEventListener('input', onOdInput);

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
      <span>${METHODS[l.method]}${l.ref ? ' (' + esc(l.ref) + ')' : ''}</span>
      <span>₱${l.amount.toFixed(2)} <a href="#" class="text-danger ms-2" onclick="removeLine(${i});return false">x</a></span>
    </div>`).join('');

  el('methodBar').innerHTML = Object.entries(METHODS).map(([v, label]) =>
    `<button type="button" class="btn btn-sm ${pay.method === v ? 'btn-danger' : 'btn-outline-secondary'}"
             onclick="setPayMethod('${v}')">${label}</button>`).join('');

  el('bills').style.display = pay.method === 'cash' ? '' : 'none';
  el('refBox').classList.toggle('d-none', pay.method === 'cash');
  el('payRef').placeholder = pay.method === 'other'
    ? 'Specify payment type (required)'
    : 'Reference no. (from the GCash, Maya or bank receipt)';
}

function renderDiff() {
  const diff = r2(dueNow() - (parseFloat(pay.amount) || 0));
  el('payDiff').textContent = '₱' + Math.abs(diff).toFixed(2);
  el('payLabel').textContent = diff > 0 ? 'Remaining' : 'Change';
}

function setPayMethod(m) {
  pay.method = m;
  pay.ref = '';
  el('payRef').value = '';
  pay.amount = m === 'cash' ? '' : (dueNow() > 0 ? dueNow().toFixed(2) : '');
  el('payAmount').value = pay.amount;
  payFail('');
  renderPay();
  renderDiff();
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
el('payRef').addEventListener('input', e => { pay.ref = e.target.value; });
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
  pay = { lines: [], method: 'cash', amount: '', ref: '' };
  el('payAmount').value = '';
  el('payRef').value = '';
  payFail('');
  renderPay();
  renderDiff();
  bootstrap.Modal.getOrCreateInstance(el('payModal')).show();
}
el('charge').addEventListener('click', openPay);

function validateEntry() {
  const amt = parseFloat(pay.amount) || 0;
  if (amt <= 0) return 'Enter the amount received.';
  if (pay.method === 'other' && !pay.ref.trim()) return 'Please specify the payment type for "Other".';
  if (pay.method !== 'cash' && amt > dueNow() + 0.009) return 'Only cash can have change. Enter the exact amount.';
  return null;
}

el('splitBtn').addEventListener('click', () => {
  const err = validateEntry();
  if (err) return payFail(err);
  const amt = r2(parseFloat(pay.amount));
  if (amt >= dueNow() - 0.009) return payFail('This amount covers the total. Press PROCEED.');
  pay.lines.push({ method: pay.method, amount: amt, ref: pay.ref.trim() });
  pay.amount = '';
  pay.ref = '';
  el('payAmount').value = '';
  el('payRef').value = '';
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
    lines.push({ method: pay.method, amount: r2(amt), ref: pay.ref.trim() });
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
    payments: lines.map(l => ({ method: l.method, amount: l.amount, reference_no: l.ref || null })),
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
el('newSale').addEventListener('click', () => {
  if (cart.length && !confirm('Clear the current sale?')) return;
  cart = [];
  uuid = makeUuid();
  el('odType').value = 'fixed';
  el('odValue').value = '';
  syncOd();
  el('error').classList.add('d-none');
  renderCart();
});

renderChips();
renderGrid();
syncOd();
renderCart();
</script>
@endsection