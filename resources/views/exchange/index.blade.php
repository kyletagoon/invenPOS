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

<form method="GET" action="{{ route('exchange.index') }}" class="row g-2 mb-4" style="max-width:520px">
    <div class="col">
        <input type="text" name="receipt" class="form-control" value="{{ $receipt }}"
               placeholder="Receipt number, e.g. R-000012 or 12" autofocus>
    </div>
    <div class="col-auto"><button class="btn btn-dark">Find receipt</button></div>
</form>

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
        <thead><tr><th>Item</th><th>Paid each</th><th>Can return</th><th style="width:110px">Return qty</th><th style="width:150px">Condition</th></tr></thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td>{{ $l['item']->p_name }}</td>
                <td>₱{{ number_format($l['unit_credit'], 2) }}</td>
                <td>{{ $l['left'] }}</td>
                <td><input type="number" min="0" max="{{ $l['left'] }}" value="0" class="form-control ret-qty"
                           name="returns[{{ $l['item']->id }}][quantity]" data-credit="{{ $l['unit_credit'] }}" data-max="{{ $l['left'] }}"></td>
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
    <input type="text" id="pSearch" class="form-control mb-2" placeholder="Search name or SKU" autocomplete="off">
    <div id="pResults" class="list-group mb-3"></div>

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
        <div class="d-flex justify-content-between fs-5 fw-bold"><span id="diffLabel">Amount due</span><span id="sumDue">₱0.00</span></div>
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
            <div class="col-md-4"><input type="text" name="payment[reference_no]" class="form-control" maxlength="100" placeholder="Reference no. / type if Other"></div>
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

    const $ = id => document.getElementById(id);
    const money = n => '₱' + Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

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

    // returned quantities
    document.querySelectorAll('.ret-qty').forEach(i => i.addEventListener('input', () => {
        const max = parseInt(i.dataset.max);
        let v = parseInt(i.value) || 0;
        if (v > max) v = max;
        if (v < 0) v = 0;
        if (String(v) !== i.value && i.value !== '') i.value = v;
        recalc();
    }));

    // search replacement items
    $('pSearch').addEventListener('input', () => {
        const q = $('pSearch').value.trim().toLowerCase();
        if (!q) { $('pResults').innerHTML = ''; return; }
        const hits = products.filter(p => p.name.toLowerCase().includes(q) || (p.sku || '').toLowerCase().includes(q)).slice(0, 8);
        $('pResults').innerHTML = hits.length
            ? hits.map(p => `<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between add" data-id="${p.id}">
                    <span>${esc(p.name)} <small class="text-muted">${esc(p.sku || '')}</small></span>
                    <span>${money(p.price)} &middot; ${p.stock} left</span></button>`).join('')
            : '<div class="list-group-item text-muted">No match.</div>';
    });

    $('pResults').addEventListener('click', e => {
        const b = e.target.closest('.add');
        if (!b) return;
        const id = b.dataset.id;
        cart[id] = Math.min((cart[id] || 0) + 1, byId[id].stock);
        $('pSearch').value = '';
        $('pResults').innerHTML = '';
        renderCart();
    });

    $('newRows').addEventListener('input', e => {
        const i = e.target.closest('.new-qty');
        if (!i) return;
        let v = parseInt(i.value) || 1;
        v = Math.max(1, Math.min(v, byId[i.dataset.id].stock));
        cart[i.dataset.id] = v;
        recalc();
        // update the row total without re-rendering (keeps the cursor in the box)
        i.closest('tr').children[3].textContent = money(byId[i.dataset.id].price * v);
    });
    $('newRows').addEventListener('click', e => {
        const b = e.target.closest('.rm');
        if (!b) return;
        delete cart[b.dataset.id];
        renderCart();
    });

    $('payAmount').addEventListener('input', () => { amountTouched = true; });
    $('payMethod').addEventListener('change', () => { amountTouched = false; recalc(); });

    // stop double clicks
    $('exchangeForm').addEventListener('submit', () => { $('submitBtn').disabled = true; });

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