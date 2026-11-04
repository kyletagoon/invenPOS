@extends('layouts.bootstrap')
@section('title', 'Exchange')

@section('content')
<h2>Exchange</h2>
<p class="text-muted">No refunds. The customer returns an item from a receipt and takes other items. Any price difference is paid.</p>

@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">
        @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
    </ul></div>
@endif
@if ($error)
    <div class="alert alert-warning">{{ $error }}</div>
@endif

<form method="GET" action="{{ route('exchange.index') }}" class="row g-2 mb-4" style="max-width:640px" id="lookupForm">
    <div class="col-12 col-sm">
        <input type="text" name="receipt" id="receiptBox" class="form-control" value="{{ $receipt }}"
               placeholder="Receipt number (R-000012 or 12)" autocomplete="off" @if (! $sale) autofocus @endif>
    </div>
    <div class="col-12 col-sm-auto d-flex gap-2">
        <button type="button" class="btn btn-dark d-inline-flex align-items-center gap-2" id="scanReceipt" aria-label="Scan the receipt QR code">
            @include('partials.qr-icon') Scan receipt
        </button>
        <button class="btn btn-outline-dark">Find</button>
    </div>
</form>

<script>
    (function () {
        const box = document.getElementById('receiptBox');
        const form = document.getElementById('lookupForm');

        // A scanner types the whole receipt number at once, so search by itself when it looks complete.
        box.addEventListener('input', () => {
            if (/^R-\d{6}$/i.test(box.value.trim())) form.submit();
        });

        // Camera scan
        document.getElementById('scanReceipt').addEventListener('click', () => {
            InvenScan.open('Scan the receipt QR code', code => {
                box.value = code;
                form.submit();
            });
        });
    })();
</script>

@if ($sale)
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm">
    @csrf
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">

    <div class="card mb-3"><div class="card-body">
        <strong>{{ $sale->receipt_no }}</strong>
        <span class="text-muted">&middot; {{ $sale->created_at->format('M d, Y h:i A') }} &middot; Cashier: {{ $sale->cashier->name ?? '-' }}</span>
    </div></div>

    <h5>1. Items being returned</h5>
    <table class="table align-middle">
        <thead><tr><th>Item</th><th>Paid each</th><th>Can return</th><th style="width:150px">Return qty</th><th style="width:210px">Condition</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td>{{ $l['item']->p_name }}</td>
                <td>₱{{ number_format($l['unit_credit'], 2) }}</td>
                <td>{{ $l['left'] }}</td>
                <td>
                    <div class="input-group">
                        <div class="input-group-text" title="Tick to return all that can be returned">
                            <input type="checkbox" class="form-check-input mt-0 ret-chk" aria-label="Return {{ $l['item']->p_name }}">
                        </div>
                        <input type="number" min="0" max="{{ $l['left'] }}" value="0" class="form-control text-center fw-semibold ret-qty"
                               name="returns[{{ $l['item']->id }}][quantity]" data-credit="{{ $l['unit_credit'] }}" data-max="{{ $l['left'] }}">
                    </div>
                </td>
                <td>
                    <select name="returns[{{ $l['item']->id }}][condition]" class="form-select">
                        <option value="good">Good (back to stock)</option>
                        <option value="damaged">Damaged</option>
                    </select>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h5 class="mt-4">2. Replacement items</h5>
    <p class="text-muted small mb-2">Tap an item to add it, or scan its QR code.</p>

    <div class="input-group mb-2">
        <input type="text" id="pSearch" class="form-control" placeholder="Search by name or SKU" autocomplete="off">
        <button type="button" class="btn btn-dark d-inline-flex align-items-center gap-2" id="scanItem" aria-label="Scan the item QR code">
            @include('partials.qr-icon') Scan item
        </button>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-2" id="catChips">
        <button type="button" class="btn btn-sm btn-dark chip" data-cat="">All</button>
        @foreach ($categories as $c)
            <button type="button" class="btn btn-sm btn-outline-secondary chip" data-cat="{{ $c->id }}">{{ $c->category_name }}</button>
        @endforeach
    </div>

    <div class="border rounded bg-white p-2 mb-3" style="max-height:340px;overflow-y:auto">
        <div class="row g-2" id="grid"></div>
    </div>

    <table class="table align-middle">
        <thead><tr><th>Item</th><th>Price</th><th style="width:110px">Qty</th><th class="text-end">Total</th><th></th></tr></thead>
        <tbody id="newRows"><tr><td colspan="5" class="text-muted">No items yet.</td></tr></tbody>
    </table>

    <div class="mb-3">
        <label class="form-label">Reason (optional)</label>
        <input type="text" name="reason" class="form-control" maxlength="255" placeholder="Wrong size, changed mind...">
    </div>

    <div class="card mb-3"><div class="card-body">
        <div class="d-flex justify-content-between"><span>Replacement items</span><span id="sumTaken">₱0.00</span></div>
        <div class="d-flex justify-content-between"><span>Returned items credit</span><span id="sumCredit">-₱0.00</span></div>
        <hr class="my-2">
        <div class="d-flex justify-content-between fs-5 fw-bold"><span>Amount due</span><span id="sumDue">₱0.00</span></div>
        <div id="warn" class="text-danger small mt-2 d-none"></div>
    </div></div>

    <div id="payBlock" class="card mb-3 d-none"><div class="card-body">
        <h6>Payment of the difference</h6>
        <div class="row g-2">
            <div class="col-md-4">
                <select name="payment[method]" id="payMethod" class="form-select">
                    <option value="cash">Cash</option>
                    <option value="gcash">GCash</option>
                    <option value="maya">Maya</option>
                    <option value="card">Card</option>
                    <option value="bank_transfer">Bank transfer</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div class="col-md-4"><input type="number" step="0.01" min="0" name="payment[amount]" id="payAmount" class="form-control" placeholder="Amount received"></div>
            <div class="col-md-4">
                <input type="text" id="payOther" name="payment[other_type]" class="form-control mb-2 d-none"
                       maxlength="40" autocomplete="off" placeholder="Payment type (example: PayPal)">
                <input type="text" id="payRef" name="payment[reference_no]" class="form-control d-none"
                       maxlength="100" autocomplete="off">
            </div>
        </div>
    </div></div>

    <button type="submit" id="submitBtn" class="btn btn-success" disabled>Complete exchange</button>
    <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary">Cancel</a>
</form>

<script>
(function () {
    const products = @json($products);
    const byId = Object.fromEntries(products.map(p => [p.id, p]));
    const cart = {}; // product id -> quantity
    let amountTouched = false;
    let activeCat = '';

    const $ = id => document.getElementById(id);
    const money = n => '₱' + Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /* ---------- the item grid ---------- */
    function visibleProducts() {
        const q = $('pSearch').value.trim().toLowerCase();
        return products.filter(p => {
            if (activeCat !== '' && String(p.category) !== String(activeCat)) return false;
            if (!q) return true;
            return p.name.toLowerCase().includes(q)
                || (p.sku || '').toLowerCase().includes(q)
                || (p.barcode || '').toLowerCase().includes(q);
        });
    }

    function renderGrid() {
        const list = visibleProducts();
        if (!list.length) {
            $('grid').innerHTML = '<div class="col-12 text-muted p-2">No items found.</div>';
            return;
        }
        $('grid').innerHTML = list.map(p => {
            const pic = p.image
                ? `<img src="${esc(p.image)}" alt="" style="width:100%;height:80px;object-fit:cover" class="rounded-top">`
                : `<div class="d-flex align-items-center justify-content-center fw-bold rounded-top" style="height:80px;background:#E7E2D8;color:#8a8173;font-size:28px">${esc(p.name.charAt(0).toUpperCase())}</div>`;
            return `<div class="col-6 col-md-4 col-lg-3">
                <button type="button" class="btn p-0 border text-start bg-white w-100 h-100 pick" data-id="${p.id}">
                    ${pic}
                    <div class="p-2">
                        <div class="small fw-semibold" style="line-height:1.2">${esc(p.name)}</div>
                        <div class="small">${money(p.price)} <span class="text-muted">&middot; ${p.stock} left</span></div>
                    </div>
                </button></div>`;
        }).join('');
    }

    function addProduct(id) {
        cart[id] = Math.min((cart[id] || 0) + 1, byId[id].stock);
        renderCart();
    }

    // Add by an exact barcode/SKU. With allowSingle, also the one remaining match.
    function addByCode(raw, allowSingle) {
        const q = String(raw).trim().toLowerCase();
        if (!q) return false;
        const exact = products.find(p => (p.barcode || '').toLowerCase() === q || (p.sku || '').toLowerCase() === q);
        let hit = exact || null;
        if (!hit && allowSingle) {
            const list = visibleProducts();
            if (list.length === 1) hit = list[0];
        }
        if (!hit) return false;
        addProduct(hit.id);
        return true;
    }

    $('grid').addEventListener('click', e => {
        const b = e.target.closest('.pick');
        if (b) addProduct(b.dataset.id);
    });

    $('catChips').addEventListener('click', e => {
        const b = e.target.closest('.chip');
        if (!b) return;
        activeCat = b.dataset.cat;
        document.querySelectorAll('.chip').forEach(c => {
            const on = c === b;
            c.classList.toggle('btn-dark', on);
            c.classList.toggle('btn-outline-secondary', !on);
        });
        renderGrid();
    });

    $('pSearch').addEventListener('input', renderGrid);

    // Enter (a USB scanner sends Enter after the code)
    $('pSearch').addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        if (addByCode($('pSearch').value, true)) {
            $('pSearch').value = '';
            renderGrid();
        }
    });

    // Camera scan
    $('scanItem').addEventListener('click', () => {
        InvenScan.open('Scan the item QR code', code => {
            if (!addByCode(code, false)) {
                $('pSearch').value = code; // shows "No items found" so the cashier sees it
                renderGrid();
            }
        });
    });

    /* ---------- the cart ---------- */
    function renderCart() {
        const ids = Object.keys(cart);
        if (!ids.length) {
            $('newRows').innerHTML = '<tr><td colspan="5" class="text-muted">No items yet.</td></tr>';
            return recalc();
        }
        $('newRows').innerHTML = ids.map((id, i) => {
            const p = byId[id];
            return `<tr>
                <td>${esc(p.name)}<input type="hidden" name="items[${i}][product_id]" value="${p.id}"></td>
                <td>${money(p.price)}</td>
                <td><input type="number" min="1" max="${p.stock}" value="${cart[id]}" class="form-control new-qty" data-id="${p.id}" name="items[${i}][quantity]"></td>
                <td class="text-end">${money(p.price * cart[id])}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger rm" data-id="${p.id}">Remove</button></td>
            </tr>`;
        }).join('');
        recalc();
    }

    function recalc() {
        let credit = 0, anyReturn = false, taken = 0;

        document.querySelectorAll('.ret-qty').forEach(i => {
            const q = parseInt(i.value) || 0;
            if (q > 0) { anyReturn = true; credit += q * parseFloat(i.dataset.credit); }
        });
        Object.keys(cart).forEach(id => { taken += byId[id].price * cart[id]; });

        credit = Math.round(credit * 100) / 100;
        taken = Math.round(taken * 100) / 100;
        const diff = Math.round((taken - credit) * 100) / 100;
        const hasItems = Object.keys(cart).length > 0;

        $('sumTaken').textContent = money(taken);
        $('sumCredit').textContent = '-' + money(credit);
        $('sumDue').textContent = money(Math.max(diff, 0));

        const warn = $('warn');
        const bad = hasItems && anyReturn && diff < 0;
        warn.classList.toggle('d-none', !bad);
        if (bad) warn.textContent = 'The replacement items are worth ' + money(-diff) + ' less than the returned items. No refunds: add more items.';

        const due = diff > 0;
        $('payBlock').classList.toggle('d-none', !due);
        if (due && !amountTouched) $('payAmount').value = diff.toFixed(2);

        $('submitBtn').disabled = !(anyReturn && hasItems && diff >= 0);
    }

    document.querySelectorAll('.ret-qty').forEach(i => i.addEventListener('input', () => {
        const max = parseInt(i.dataset.max);
        let v = parseInt(i.value) || 0;
        if (v > max) v = max;
        if (v < 0) v = 0;
        if (String(v) !== i.value && i.value !== '') i.value = v;
        const chk = i.closest('td').querySelector('.ret-chk');
        if (chk) chk.checked = v > 0;
        recalc();
    }));

    // Tick = fill in the most that can be returned. Untick = back to 0.
    document.querySelectorAll('.ret-chk').forEach(c => c.addEventListener('change', () => {
        const i = c.closest('td').querySelector('.ret-qty');
        i.value = c.checked ? i.dataset.max : 0;
        recalc();
    }));

    $('newRows').addEventListener('input', e => {
        const i = e.target.closest('.new-qty');
        if (!i) return;
        let v = parseInt(i.value) || 1;
        v = Math.max(1, Math.min(v, byId[i.dataset.id].stock));
        cart[i.dataset.id] = v;
        recalc();
        i.closest('tr').children[3].textContent = money(byId[i.dataset.id].price * v);
    });
    $('newRows').addEventListener('click', e => {
        const b = e.target.closest('.rm');
        if (!b) return;
        delete cart[b.dataset.id];
        renderCart();
    });

    $('payAmount').addEventListener('input', () => { amountTouched = true; });
    // Reference box: 6 digits for GCash, Maya, Bank transfer and Other (Other also asks its type). Same rule as the POS.
    function syncRef() {
        const m = $('payMethod').value;
        const needs = ['gcash', 'maya', 'bank_transfer', 'other'].includes(m);
        $('payRef').classList.toggle('d-none', m === 'cash');
        $('payOther').classList.toggle('d-none', m !== 'other');
        $('payRef').inputMode = needs ? 'numeric' : 'text';
        $('payRef').maxLength = needs ? 6 : 100;
        $('payRef').placeholder = needs ? 'Last 6 digits of the reference no.' : 'Approval code (optional)';
        $('payRef').value = '';
        $('payOther').value = '';
    }
    $('payRef').addEventListener('input', () => {
        if (['gcash', 'maya', 'bank_transfer', 'other'].includes($('payMethod').value)) {
            $('payRef').value = $('payRef').value.replace(/\D/g, '').slice(0, 6);
        }
    });
    $('payMethod').addEventListener('change', () => { amountTouched = false; syncRef(); recalc(); });

    $('exchangeForm').addEventListener('submit', () => { $('submitBtn').disabled = true; });

    syncRef();
    renderGrid();
    renderCart();
})();
</script>
@endif

<h5 class="mt-5">{{ auth()->user()->hasRole('admin') ? 'Recent exchanges' : 'My recent exchanges' }}</h5>
<table class="table table-sm align-middle">
    <thead><tr><th>When</th><th>Original</th><th>Exchange receipt</th><th>By</th><th>Reason</th></tr></thead>
    <tbody>
    @forelse ($recent as $x)
        <tr>
            <td>{{ $x->created_at->format('M d, h:i A') }}</td>
            <td>{{ $x->sale->receipt_no ?? '-' }}</td>
            <td>@if ($x->exchangeSale)<a href="{{ route('pos.receipt', $x->exchangeSale) }}">{{ $x->exchangeSale->receipt_no }}</a>@endif</td>
            <td>{{ $x->user->name ?? '-' }}</td>
            <td>{{ $x->reason }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-muted">No exchanges yet.</td></tr>
    @endforelse
    </tbody>
</table>
@endsection