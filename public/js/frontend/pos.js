const frontend_pos = JSON.parse(document.currentScript.previousElementSibling.textContent);

const CSRF = frontend_pos.csrf;
const CHECKOUT_URL = frontend_pos.checkoutUrl;
let PRODUCTS = frontend_pos.products;
const EVENT_PRICES = frontend_pos.eventPrices;
PRODUCTS.forEach(p => {
  const e = EVENT_PRICES[p.id];
  if (e) { p.regular_price = p.selling_price; p.selling_price = e.price; p.event = e.name; }
});
const CATEGORIES = frontend_pos.categories;
const MAX_PERCENT = 100;
const METHODS = { cash: 'Cash', gcash: 'G-Cash', maya: 'Maya', bank_transfer: 'Bank transfer', card: 'Card', other: 'Other' };
const PAYMENT_TYPES = frontend_pos.paymentTypes.map(type => ({
  name: type.name,
  method: ({ CASH: 'cash', GCASH: 'gcash', MAYA: 'maya', BANKTRANSFER: 'bank_transfer', CARD: 'card' })[type.name_key] || 'other',
}));
const BILLS = [10, 20, 50, 100, 200, 300, 400, 500, 1000];
const REF_METHODS = ['gcash', 'maya', 'bank_transfer', 'card', 'other'];
const PAY_QR = frontend_pos.paymentQr;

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
  return { subtotal, od, base, total: base };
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

function setCat(id) { activeCat = id; renderChips(); loadCatalog(1); }

function renderGrid() {
  const list = filtered();
  el('grid').innerHTML = list.length ? list.map(p => `
    <div class="col-12 col-md-6">
      <button type="button" class="sc-product-button" onclick="addById(${p.id})" aria-label="Add ${esc(p.p_name)} to sale">
        ${p.image_url
          ? `<img loading="lazy" decoding="async" src="${esc(p.image_url)}" alt="" class="sc-product-image">`
          : `<span class="sc-product-placeholder" aria-hidden="true">${esc(p.p_name.charAt(0).toUpperCase())}</span>`}
        <span class="sc-product-copy">
          <span class="sc-product-name">${esc(p.p_name)}</span>
          <span class="sc-product-stock">${p.p_quantity} in stock</span>
          ${p.event ? `<span class="badge bg-danger">${esc(p.event)}</span>` : ''}
          <span class="sc-product-price">${p.event ? `<s>₱${p.regular_price.toFixed(2)}</s> ` : ''}₱${p.selling_price.toFixed(2)}</span>
        </span>
        <span class="sc-product-add" aria-hidden="true">+</span>
      </button>
    </div>`).join('') : '<p class="text-muted">No products found.</p>';
}

function addById(id) { addProduct(PRODUCTS.find(x => x.id === id)); }

function addProduct(p) {
  if (!p) return;
  const id = p.id;
  if (p.p_quantity < 1) { appAlert(p.p_name + ' is out of stock.', 'Out of stock'); return; }
  const found = cart.find(l => l.id === id);
  if (found) {
      if (found.qty >= p.p_quantity) { showScanNote('Maximum available stock reached for ' + p.p_name + '.', false); return; }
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
    if (v > l.stock) showScanNote('Only ' + l.stock + ' of ' + l.name + ' available.', false);
    renderCart();
}

function renderCart() {
  const itemCount = cart.reduce((s, l) => s + l.qty, 0);
  el('count').textContent = itemCount + (itemCount === 1 ? ' item' : ' items');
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
            <button class="btn btn-outline-secondary px-2" aria-label="Decrease quantity of ${esc(l.name)}" onclick="changeQty(${i},-1)">−</button>
            <input type="number" class="form-control qty-input p-1" value="${l.qty}" min="1" max="${l.stock}" onfocus="this.dataset.previous = this.value; this.value = ''" onblur="if (!this.value) this.value = this.dataset.previous" onchange="setQty(${i}, this.value)" aria-label="Quantity of ${esc(l.name)}" aria-describedby="stockLimit${i}">
            <button class="btn btn-outline-secondary px-2" aria-label="Increase quantity of ${esc(l.name)}" onclick="changeQty(${i},1)" ${l.qty >= l.stock ? 'disabled title="Maximum available stock reached"' : ''}>+</button>
        </div>

        <div class="d-flex gap-1">
            <button type="button" class="btn btn-sm ${d > 0 ? 'btn-success' : 'btn-outline-success'} py-1 px-2" onclick="openDisc('item',${i})" title="Discount" aria-label="Discount for ${esc(l.name)}">%</button>
            <button type="button" class="btn btn-sm btn-outline-danger py-1 px-2" onclick="removeItem(${i})">Remove item</button>
        </div>
      </div>
      <div id="stockLimit${i}" class="small text-muted mt-1">${l.qty >= l.stock ? 'Maximum available stock reached (' + l.stock + ').' : ''}</div>
      ${d > 0 ? `
      <div class="disc-bar rounded px-2 py-1 mt-2 small d-flex justify-content-between align-items-center">
        <span><strong>Discount −₱${d.toFixed(2)} each</strong>${how} · saves ₱${(d * l.qty).toFixed(2)}</span>
        <a href="#" aria-label="Remove item discount" class="text-danger fw-bold text-decoration-none" onclick="clearItemDisc(${i});return false">X</a>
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
function paymentNotice(msg) { el('paySplitStatus').textContent = msg; }
function splitMethodUsed(method, type = '') {
  return pay.lines.some(line => line.method === method &&
    (method !== 'other' || line.other.trim().toLowerCase() === type.trim().toLowerCase()));
}
function splitMethodUnavailable(method, type = '') {
  return splitMethodUsed(method, type);
}

function renderPay() {
  el('payDue').textContent = '₱' + dueNow().toFixed(2);
  el('payOrderTotal').textContent = '₱' + totals().total.toFixed(2);
  el('payAddedTotal').textContent = '₱' + pay.lines.reduce((sum, line) => sum + line.amount, 0).toFixed(2);
  el('payEmpty').classList.toggle('d-none', pay.lines.length > 0);
  el('payLines').innerHTML = pay.lines.map((l, i) => `
    <div class="sc-payment-line">
      <div class="sc-payment-copy"><strong>${METHODS[l.method]}${l.method === 'other' && l.other ? ': ' + esc(l.other) : ''}</strong>${l.ref ? `<small class="text-muted">Reference: ${esc(l.ref)}</small>` : ''}</div>
      <strong class="sc-payment-amount">₱${l.amount.toFixed(2)}</strong>
      <button type="button" class="btn btn-sm btn-outline-danger sc-payment-remove" aria-label="Remove ${METHODS[l.method]} payment of ₱${l.amount.toFixed(2)}" onclick="removeLine(${i})">Remove</button>
    </div>`).join('');

  el('methodBar').innerHTML = PAYMENT_TYPES.map(({method, name}, index) =>
    `<button type="button" class="btn btn-sm ${pay.method === method && (method !== 'other' || pay.other === name) ? 'btn-danger fw-bold' : 'btn-outline-secondary'}" ${splitMethodUnavailable(method, method === 'other' ? name : '') ? `disabled title="Already added to split payments"` : ''} onclick="selectPaymentType(${index})">${esc(name)}</button>`).join('');

  const hasAvailableSplitMethod = PAYMENT_TYPES.some(({method, name}) => !splitMethodUsed(method, method === 'other' ? name : ''));
  el('paySplitHelp').textContent = pay.lines.length && !hasAvailableSplitMethod
    ? 'All available payment methods have been used. Remove a payment to adjust its amount.'
    : pay.lines.length
    ? 'Choose an unused payment method. Only methods already added are unavailable.'
    : 'Enter the amount received, then choose Add split to pay the balance with another method.';

  el('bills').style.display = pay.method === 'cash' ? '' : 'none';
  el('payExact').classList.toggle('d-none', pay.method !== 'cash');
  el('refBox').classList.toggle('d-none', !pay.method || pay.method === 'cash');

  const qr = PAY_QR[pay.method];
  el('qrBox').classList.toggle('d-none', !qr);
  if (qr) el('qrImg').src = qr;

  const isRef = REF_METHODS.includes(pay.method);
  el('otherBox').classList.toggle('d-none', pay.method !== 'other');
  const pr = el('payRef');
  const digitsOnly = ['gcash', 'maya', 'other'].includes(pay.method);
  pr.inputMode = digitsOnly ? 'numeric' : 'text';
  pr.maxLength = 40;
  pr.placeholder = digitsOnly ? 'Full reference (digits only)' : 'Full reference from the payment receipt';
  el('refLabel').textContent = 'Full payment reference number';
  el('refHelp').textContent = isRef ? "Verify the incoming payment in the store’s account, then enter the full reference number. Send payment screenshots to the store’s Messenger; no upload is needed here." : '';
  window.PaymentReceipt?.render();
}

function renderDiff() {
  const diff = r2(dueNow() - (parseFloat(pay.amount) || 0));
  const cash = pay.method === 'cash';
  el('payDiff').textContent = cash ? '₱' + Math.max(0, -diff).toFixed(2) : 'Verify received funds';
  el('payLabel').textContent = cash ? 'Change to return' : 'Before proceeding';
  el('payDiff').className = cash ? 'fw-bold sc-payment-change-value' : 'fw-semibold small';
}

function selectPaymentType(index) {
  const {method, name} = PAYMENT_TYPES[index];
  setPayMethod(method, method === 'other' ? name : '');
}

function setPayMethod(m, type = '') {
  if (splitMethodUsed(m, type)) return payFail('This payment method is already added. Choose another method or remove its existing payment.');
  window.PaymentReceipt?.reset();
  pay.method = m; pay.ref = ''; pay.other = type;
  el('payRef').value = ''; el('payOther').value = type;
  pay.amount = m === 'cash' ? '' : (dueNow() > 0 ? dueNow().toFixed(2) : '');
  el('payAmount').value = pay.amount;
  payFail('');
  renderPay(); renderDiff();
  if (m !== 'cash') setTimeout(() => el('payRef').focus(), 60);
}

function addBill(b) { pay.amount = r2(b).toFixed(2); el('payAmount').value = pay.amount; window.PaymentReceipt?.invalidate(); payFail(''); renderDiff(); }
function removeLine(i) {
  pay.lines.splice(i, 1); renderPay(); renderDiff();
  paymentNotice('Payment removed. Remaining balance: ₱' + dueNow().toFixed(2) + '.');
  el('payAmount').focus();
}

el('bills').innerHTML = BILLS.map(b => `<div class="col-4"><button type="button" class="bill-btn w-100 shadow-sm" onclick="addBill(${b})">${b}</button></div>`).join('');

el('payAmount').addEventListener('input', e => { pay.amount = e.target.value; payFail(''); renderDiff(); });
el('payRef').addEventListener('input', e => { pay.ref = e.target.value; payFail(''); });
el('payOther').addEventListener('input', e => { pay.other = e.target.value; payFail(''); });
el('payClear').addEventListener('click', e => { e.preventDefault(); pay.amount = ''; el('payAmount').value = ''; window.PaymentReceipt?.invalidate(); renderDiff(); el('payAmount').focus(); });
el('payExact').addEventListener('click', () => { pay.amount = dueNow().toFixed(2); el('payAmount').value = pay.amount; window.PaymentReceipt?.invalidate(); payFail(''); renderDiff(); });

function openPay() {
  window.PaymentReceipt?.reset();
  el('error').classList.add('d-none');
  if (!cart.length) return;
  pay = { lines: [], method: '', amount: '', ref: '', other: '' };
  paymentNotice('');
  el('payAmount').value = ''; el('payRef').value = ''; el('payOther').value = '';
  payFail(''); renderPay(); renderDiff();
  if (PAYMENT_TYPES.length) selectPaymentType(0);
  else payFail('No payment methods are available. Ask an administrator to add one.');
  bootstrap.Modal.getOrCreateInstance(el('payModal')).show();
}

function startCharge() { if (!cart.length) return; if (hasManualDiscount()) showReview(); else openPay(); }
el('charge').addEventListener('click', startCharge);

function validateEntry() {
  if (!pay.method) return 'Select a payment method.';
  const amt = parseFloat(pay.amount) || 0;
  if (amt <= 0) return 'Enter the amount received.';
  if (!el('payAmount').checkValidity()) return 'Enter a payment amount in whole pesos or centavos.';
  if (pay.method === 'other' && !pay.other.trim()) return 'Please specify the payment type for "Other".';
  if (REF_METHODS.includes(pay.method)) {
    const ref = pay.ref.trim();
    if (['gcash', 'maya', 'other'].includes(pay.method) && !/^[0-9]{6,40}$/.test(pay.ref)) return 'Enter the full payment reference using 6–40 digits only.';
    if (!/^[A-Za-z0-9][A-Za-z0-9._\/-]{5,39}$/.test(ref.replace(/\s+/g,''))) return 'Enter the full payment reference (6–40 letters, digits, or reference separators).';
    const type = pay.other.trim().toLowerCase();
    if (pay.lines.some(l => l.method === pay.method && l.ref.replace(/[^a-z0-9]/gi,'').toUpperCase() === ref.replace(/[^a-z0-9]/gi,'').toUpperCase() && (l.other || '').toLowerCase() === type)) return 'That reference number is already added to this sale.';
  }
  if (pay.method !== 'cash') { const error = window.PaymentReceipt ? window.PaymentReceipt.validate() : 'Payment verification is loading. Please wait.'; if (error) return error; }
  if (pay.method !== 'cash' && amt > dueNow() + 0.009) return 'Only cash can have change. Enter the exact amount.';
  return null;
}

el('splitBtn').addEventListener('click', () => {
  if (splitMethodUsed(pay.method, pay.other)) return payFail('This payment method is already added. Choose another method.');
  const err = validateEntry();
  if (err) return payFail(err);
  const amt = r2(parseFloat(pay.amount));
  if (amt >= dueNow() - 0.009) return payFail('This amount covers the total. Press PROCEED.');
  const addedMethod = pay.method === 'other' ? pay.other : METHODS[pay.method];
  pay.lines.push({ method: pay.method, amount: amt, ref: pay.ref.trim(), other: pay.other.trim(), ...(window.PaymentReceipt?.details() || {}) });
  window.PaymentReceipt?.reset();
  pay.amount = ''; pay.ref = '';
  el('payAmount').value = ''; el('payRef').value = '';
  payFail('');
  const nextMethod = PAYMENT_TYPES.findIndex(({method, name}) => !splitMethodUsed(method, method === 'other' ? name : ''));
  if (nextMethod >= 0) selectPaymentType(nextMethod);
  else {
    pay.method = ''; pay.other = ''; el('payOther').value = '';
    renderPay(); renderDiff();
  }
  paymentNotice('₱' + amt.toFixed(2) + ' ' + addedMethod + ' payment added. Remaining balance: ₱' + dueNow().toFixed(2) + '.' + (nextMethod >= 0 ? ' Continue with the selected method.' : ' Remove a payment if you need to adjust its amount.'));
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
    payments: lines.map(l => ({ method: l.method, amount: l.amount, reference_no: l.ref || null, other_type: l.method === 'other' ? (l.other || null) : null, manually_verified:!!l.verified })),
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
        lastReceipt = {url: data.receipt_url, number: data.receipt_no};
        el('openReceipt').href = lastReceipt.url;
        openSavedReceipt();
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

let lastReceipt = null;
let receiptPrinting = false;

async function openSavedReceipt() {
  if (!lastReceipt || receiptPrinting) return;
  receiptPrinting = true;
  const receipt = lastReceipt;
  el('savedReceipt').hidden = false;
  el('savedReceipt').className = 'alert alert-success py-2 mb-2 small';
  el('savedReceiptStatus').textContent = 'Sale ' + receipt.number + ' saved. Opening receipt…';
  el('retryReceipt').disabled = true;
  let iframe;
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(receipt.url, {headers: {Accept: 'text/html'}, signal: controller.signal});
    if (!response.ok) throw new Error('Receipt unavailable');
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const paper = doc.querySelector('.receipt[data-receipt-number]');
    if (!paper || paper.dataset.receiptNumber !== receipt.number) throw new Error('Receipt unavailable');
    iframe = document.createElement('iframe');
    iframe.title = 'Saved sale receipt for printing';
    Object.assign(iframe.style, {position: 'fixed', width: '1px', height: '1px', border: '0', left: '-10000px'});
    // Print only the saved receipt, without starting another copy of the application.
    const loaded = new Promise((resolve, reject) => {
      const loadTimeout = setTimeout(() => reject(new Error('Receipt load timed out')), 15000);
      iframe.onload = () => { clearTimeout(loadTimeout); resolve(); };
      iframe.onerror = () => { clearTimeout(loadTimeout); reject(new Error('Receipt unavailable')); };
    });
    iframe.srcdoc = '<!doctype html><html><head><meta charset="utf-8">' +
      [...doc.querySelectorAll('link[rel="stylesheet"], style')].map(node => node.outerHTML).join('') +
      '</head><body>' + paper.outerHTML + '</body></html>';
    document.body.appendChild(iframe);
    await loaded;
    await Promise.race([iframe.contentDocument.fonts.ready, new Promise(resolve => setTimeout(resolve, 3000))]);
    iframe.contentWindow.focus();
    iframe.contentWindow.print();
    el('savedReceiptStatus').textContent = 'Sale ' + receipt.number + ' saved. Receipt opened for printing. If needed, print it again below.';
    iframe.contentWindow.addEventListener('afterprint', () => iframe.remove(), {once: true});
    setTimeout(() => iframe.remove(), 60000);
  } catch (error) {
    iframe?.remove();
    el('savedReceipt').className = 'alert alert-warning py-2 mb-2 small';
    el('savedReceiptStatus').textContent = 'Sale ' + receipt.number + ' is saved, but the receipt could not be opened for printing. Retry or open the saved receipt below. Do not charge the customer again.';
  } finally {
    clearTimeout(timeout);
    receiptPrinting = false;
    el('retryReceipt').disabled = false;
    if (lastReceipt !== receipt) openSavedReceipt();
  }
}
el('retryReceipt').addEventListener('click', openSavedReceipt);

let searchTimer;
let catalogPage = 1;
let catalogHasMore = frontend_pos.hasMoreProducts;
let catalogRequest = null;
function applyEventPrices(products, prices) {
  return products.map(product => {
    const event = prices[product.id];
    if (event) return {...product, regular_price: product.selling_price, selling_price: event.price, event: event.name};
    return product;
  });
}
async function fetchCatalog(term, page = 1, exact = false, signal = undefined) {
  const url = new URL(frontend_pos.catalogUrl, location.href);
  url.searchParams.set('q', term);
  url.searchParams.set('page', page);
  if (exact) url.searchParams.set('exact', '1');
  else if (activeCat) url.searchParams.set('category_id', activeCat);
  const response = await fetch(url, {headers: {Accept: 'application/json'}, signal});
  if (!response.ok) throw new Error('Catalogue unavailable');
  const data = await response.json();
  return {...data, products: applyEventPrices(data.products, data.eventPrices)};
}
function catalogControls() {
  el('catalogPrevious').disabled = catalogPage <= 1;
  el('catalogNext').disabled = !catalogHasMore;
  el('catalogPrevious').hidden = catalogPage <= 1 && !catalogHasMore;
  el('catalogNext').hidden = catalogPage <= 1 && !catalogHasMore;
  el('catalogStatus').textContent = 'Page ' + catalogPage + ' · ' + PRODUCTS.length + ' products';
}
async function loadCatalog(page = 1) {
  catalogRequest?.abort();
  const request = catalogRequest = new AbortController();
  el('catalogStatus').textContent = 'Loading products…';
  el('catalogPrevious').disabled = el('catalogNext').disabled = true;
  try {
    const data = await fetchCatalog(el('search').value.trim(), page, false, request.signal);
    if (request !== catalogRequest) return;
    PRODUCTS = data.products;
    catalogPage = page; catalogHasMore = data.hasMore;
    renderGrid(); catalogControls();
  } catch (error) {
    if (error.name === 'AbortError') return;
    catalogControls();
    el('catalogStatus').textContent = 'Could not load products. Try searching again.';
  }
}
el('catalogPrevious').addEventListener('click', () => loadCatalog(catalogPage - 1));
el('catalogNext').addEventListener('click', () => loadCatalog(catalogPage + 1));
el('search').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => loadCatalog(1), 250); });
el('search').addEventListener('keydown', async e => {
  if (e.key !== 'Enter') return;
  e.preventDefault(); clearTimeout(searchTimer);
  const term = e.target.value.trim();
  if (!term) return;
  try {
    let data = await fetchCatalog(term, 1, true);
    if (!data.products.length) data = await fetchCatalog(term);
    if (data.products.length === 1 && !data.hasMore) {
      addProduct(data.products[0]); e.target.value = ''; loadCatalog(1);
    } else { loadCatalog(1); }
  } catch (error) { showScanNote('Could not search products. Please retry.', false); }
});

let scanNoteTimer = null;
function showScanNote(msg, ok) {
  const n = el('scanNote');
  n.textContent = msg;
  n.className = 'small mb-2 fw-bold ' + (ok ? 'text-success' : 'text-danger');
  clearTimeout(scanNoteTimer);
  scanNoteTimer = setTimeout(() => { n.textContent = ''; }, 4000);
}

async function addByScan(raw) {
  try {
    const data = await fetchCatalog(String(raw).trim(), 1, true);
    const p = data.products[0];
    if (!p) showScanNote('No product found for "' + raw + '".', false);
    else if (p.p_quantity < 1) showScanNote(p.p_name + ' is out of stock.', false);
    else {
      const inCart = cart.find(line => line.id === p.id);
      if (inCart && inCart.qty >= p.p_quantity) showScanNote('Only ' + p.p_quantity + ' of ' + p.p_name + ' in stock.', false);
      else { addProduct(p); showScanNote('Added: ' + p.p_name, true); }
    }
  } catch (error) { showScanNote('Could not look up this code. Please scan again.', false); }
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
function registerSaleWarning() {
  window.UnsavedChanges.register('pos-sale', {
    label: 'current POS sale', isDirty: () => cart.length > 0,
    isBusy: () => checkoutPending,
    message: 'Your current sale has not been completed. Leaving will discard its items, discounts and payment details.',
    busyMessage: 'Your sale is being saved. Please wait for it to finish before leaving.'
  });
}
if (window.UnsavedChanges) registerSaleWarning();
else window.addEventListener('unsaved-ready', registerSaleWarning, {once: true});
renderChips(); renderGrid(); renderCart(); catalogControls();
