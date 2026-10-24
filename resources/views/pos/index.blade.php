@extends('layouts.bootstrap')
@section('title', 'POS')

@section('content')
<div class="row g-3">
  <div class="col-lg-8">
    <input id="search" class="form-control form-control-lg" autofocus
           placeholder="Scan or type SKU / barcode / name, then press Enter">
    <div id="results" class="list-group mt-1"></div>

    <table class="table align-middle mt-3">
      <thead>
        <tr><th>Item</th><th>Price</th><th style="width:90px">Qty</th>
            <th style="width:230px">Discount</th><th class="text-end">Total</th><th></th></tr>
      </thead>
      <tbody id="cart"></tbody>
    </table>
    <p id="emptyCart" class="text-muted">Cart is empty. Scan or search an item.</p>
  </div>

  <div class="col-lg-4">
    <div class="card">
      <div class="card-body">
        <div class="d-flex justify-content-between"><span>Subtotal</span><strong id="subtotal">0.00</strong></div>

        <label class="form-label mt-2 mb-1">Order discount</label>
        <div class="input-group mb-2">
          <select id="odType" class="form-select" style="max-width:110px">
            <option value="">None</option><option value="fixed">PHP</option><option value="percent">%</option>
          </select>
          <input id="odValue" type="number" min="0" step="0.01" class="form-control" value="0">
        </div>
        <div class="d-flex justify-content-between"><span>Discount</span><span id="odAmount">0.00</span></div>
        <hr>
        <div class="d-flex justify-content-between fs-4"><span>Total</span><strong id="total">0.00</strong></div>

        <h6 class="mt-3">Payments</h6>
        <div id="payments"></div>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="addPayment">+ Add payment</button>
        <div class="d-flex justify-content-between mt-2"><span id="remainingLabel">Remaining</span><strong id="remaining">0.00</strong></div>

        <div id="error" class="alert alert-danger mt-3 d-none"></div>
        <button id="complete" class="btn btn-success btn-lg w-100 mt-3">Complete Order</button>
      </div>
    </div>
  </div>
</div>

<script>
const CSRF = '{{ csrf_token() }}';
const SEARCH_URL = '{{ route('pos.search') }}';
const CHECKOUT_URL = '{{ route('pos.checkout') }}';

let cart = [];
let payments = [{ method: 'Cash', amount: '', reference_no: '' }];
let uuid = makeUuid();
const el = id => document.getElementById(id);
const r2 = n => Math.round(n * 100) / 100;

function makeUuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
    const r = Math.random() * 16 | 0;
    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
  });
}

function discountOf(type, value, amount) {
  value = parseFloat(value) || 0;
  if (type === 'fixed') return r2(Math.min(Math.max(value, 0), amount));
  if (type === 'percent') return r2(amount * Math.min(Math.max(value, 0), 100) / 100);
  return 0;
}

function lineTotal(l) {
  const gross = r2(l.price * l.qty);
  return r2(gross - discountOf(l.dtype, l.dvalue, gross));
}

function addProduct(p) {
  if (p.p_quantity < 1) { alert(p.p_name + ' is out of stock.'); return; }
  const found = cart.find(l => l.id === p.id);
  if (found) { found.qty = Math.min(found.qty + 1, p.p_quantity); }
  else { cart.push({ id: p.id, name: p.p_name, price: p.selling_price, stock: p.p_quantity, qty: 1, dtype: '', dvalue: 0 }); }
  renderCart();
}

function renderCart() {
  el('emptyCart').style.display = cart.length ? 'none' : '';
  el('cart').innerHTML = cart.map((l, i) => `
    <tr>
      <td>${l.name}</td>
      <td>${l.price.toFixed(2)}</td>
      <td><input type="number" min="1" max="${l.stock}" value="${l.qty}" class="form-control form-control-sm"
           oninput="cart[${i}].qty=Math.min(${l.stock},Math.max(1,parseInt(this.value)||1));update()"></td>
      <td><div class="input-group input-group-sm">
        <select class="form-select" style="max-width:90px" onchange="cart[${i}].dtype=this.value;update()">
          <option value="" ${l.dtype===''?'selected':''}>None</option>
          <option value="fixed" ${l.dtype==='fixed'?'selected':''}>PHP</option>
          <option value="percent" ${l.dtype==='percent'?'selected':''}>%</option>
        </select>
        <input type="number" min="0" step="0.01" class="form-control" value="${l.dvalue}"
               oninput="cart[${i}].dvalue=this.value;update()">
      </div></td>
      <td class="text-end" id="lt${i}">${lineTotal(l).toFixed(2)}</td>
      <td><button class="btn btn-sm btn-outline-danger" onclick="cart.splice(${i},1);renderCart()">x</button></td>
    </tr>`).join('');
  update();
}

function renderPayments() {
  el('payments').innerHTML = payments.map((p, i) => `
    <div class="input-group input-group-sm mb-1">
      <select class="form-select" style="max-width:110px" onchange="payments[${i}].method=this.value">
        ${['Cash','G-Cash','Maya','Card','Bank Transfer','Other'].map(m =>
          `<option value="${m}" ${p.method===m?'selected':''}>${m}</option>`).join('')}
      </select>
      <input type="number" min="0" step="0.01" class="form-control" placeholder="Amount" value="${p.amount}"
             oninput="payments[${i}].amount=this.value;update()">
      <input type="text" class="form-control" placeholder="Ref no." value="${p.reference_no}"
             oninput="payments[${i}].reference_no=this.value">
      <button class="btn btn-outline-danger" onclick="payments.splice(${i},1);renderPayments();update()">x</button>
    </div>`).join('');
}

function update() {
  let subtotal = 0;
  cart.forEach((l, i) => {
    const t = lineTotal(l);
    subtotal += t;
    const cell = el('lt' + i);
    if (cell) cell.textContent = t.toFixed(2);
  });
  subtotal = r2(subtotal);
  const od = discountOf(el('odType').value, el('odValue').value, subtotal);
  const total = r2(subtotal - od);
  const paid = r2(payments.reduce((s, p) => s + (parseFloat(p.amount) || 0), 0));
  el('subtotal').textContent = subtotal.toFixed(2);
  el('odAmount').textContent = od.toFixed(2);
  el('total').textContent = total.toFixed(2);
  const diff = r2(total - paid);
  el('remaining').textContent = Math.abs(diff).toFixed(2);
  el('remainingLabel').textContent = diff > 0 ? 'Remaining' : 'Change';
}

el('odType').addEventListener('change', update);
el('odValue').addEventListener('input', update);
el('addPayment').addEventListener('click', () => {
  payments.push({ method: 'Cash', amount: '', reference_no: '' });
  renderPayments();
});

el('search').addEventListener('keydown', async e => {
  if (e.key !== 'Enter') return;
  e.preventDefault();
  const q = e.target.value.trim();
  if (!q) return;
  const res = await fetch(SEARCH_URL + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
  const list = await res.json();
  e.target.value = '';
  el('results').innerHTML = '';
  if (list.length === 1) { addProduct(list[0]); return; }
  if (list.length === 0) { alert('No product found.'); return; }
  list.forEach(p => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'list-group-item list-group-item-action';
    b.textContent = `${p.p_name} (${p.sku || '-'}) - PHP ${p.selling_price.toFixed(2)} - stock ${p.p_quantity}`;
    b.onclick = () => { addProduct(p); el('results').innerHTML = ''; el('search').focus(); };
    el('results').appendChild(b);
  });
});

el('complete').addEventListener('click', async () => {
  const box = el('error');
  box.classList.add('d-none');
  el('complete').disabled = true;

  const payload = {
    client_uuid: uuid,
    items: cart.map(l => ({
      product_id: l.id, quantity: l.qty,
      discount_type: l.dtype || null, discount_value: parseFloat(l.dvalue) || 0,
    })),
    order_discount_type: el('odType').value || null,
    order_discount_value: parseFloat(el('odValue').value) || 0,
    payments: payments.filter(p => parseFloat(p.amount) > 0).map(p => ({
      method: String(p.method).toLowerCase().replace(' ', '_'), amount: parseFloat(p.amount), reference_no: p.reference_no || null,
    })),
  };

  try {
    const res = await fetch(CHECKOUT_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
      body: JSON.stringify(payload),
    });
    const data = await res.json();
    if (res.ok) { window.location = data.receipt_url; return; }
    box.textContent = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Something went wrong.');
    box.classList.remove('d-none');
  } catch (err) {
    box.textContent = 'Network error. Try again.';
    box.classList.remove('d-none');
  }
  el('complete').disabled = false;
});

renderPayments();
renderCart();
</script>
@endsection