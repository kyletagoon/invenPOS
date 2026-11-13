@extends('layouts.bootstrap')
@section('title', 'Exchange')
@section('content')
<h2>Exchange</h2>
<p class="text-muted">One-for-one: the same product, even if its price changed, or another product at the same unit price originally paid after discounts. No refunds or additional payment.</p>
@if($errors->any())
<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif
@if($error)<div class="alert alert-warning">{{ $error }}</div>@endif
<form method="GET" action="{{ route('exchange.index') }}" class="d-flex gap-2 mb-4" id="lookupForm">
    <input class="form-control" style="max-width:360px" name="receipt" id="receiptBox" value="{{ $receipt }}" placeholder="Receipt number (R-000012 or 12)" aria-label="Receipt number" required>
    <button type="button" class="btn btn-dark" id="scanReceipt">Scan</button>
    <button class="btn btn-outline-dark">Find</button>
</form>
@if($sale)
<form method="POST" action="{{ route('exchange.store') }}" id="exchangeForm">
    @csrf
    <input type="hidden" name="original_sale_id" value="{{ $sale->id }}">
    <div class="alert alert-info"><strong>{{ $sale->receipt_no }}</strong> · {{ $sale->created_at->format('M d, Y h:i A') }}<br>Select return quantities and condition, then match replacements for each item. You can split a quantity across different eligible products.</div>
    @foreach($lines as $line)
    @php $item = $line['item']; $paidCents = $line['paid_cents']; @endphp
    <section class="card mb-3 exchange-line" data-line="{{ $item->id }}" data-name="{{ $item->p_name }}">
        <div class="card-header"><strong>{{ $item->p_name }}</strong> → replacement items <span class="text-muted">· ₱{{ number_format($paidCents / 100, 2) }} paid each · {{ $line['left'] }} returnable</span></div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-sm-4"><label class="form-label" for="return-{{ $item->id }}">Return quantity</label>
                    <input id="return-{{ $item->id }}" class="form-control return-qty" name="returns[{{ $item->id }}][quantity]" type="number" min="0" max="{{ $line['left'] }}" step="1" value="{{ old('returns.'.$item->id.'.quantity', 0) }}">
                </div>
                <div class="col-sm-4"><label class="form-label" for="condition-{{ $item->id }}">Condition</label>
                    <select id="condition-{{ $item->id }}" class="form-select" name="returns[{{ $item->id }}][condition]">
                        <option value="good" @selected(old('returns.'.$item->id.'.condition', 'good') === 'good')>Good — return to stock</option>
                        <option value="damaged" @selected(old('returns.'.$item->id.'.condition') === 'damaged')>Damaged — keep out of saleable stock</option>
                    </select>
                </div>
            </div>
            <template class="replacement-template">
                <div class="row g-2 mb-2 replacement-row">
                    <input type="hidden" data-field="sale_item_id" value="{{ $item->id }}">
                    <div class="col-sm-7"><select class="form-select replacement-product" data-field="product_id" aria-label="Replacement for {{ $item->p_name }}" required>
                        <option value="">Choose an eligible replacement</option>
                        @foreach($products as $product)
                            @if($product['id'] === $item->product_id || (int) round($product['price'] * 100) === $paidCents)
                            <option value="{{ $product['id'] }}" data-stock="{{ $product['stock'] }}" data-sku="{{ $product['sku'] }}" data-barcode="{{ $product['barcode'] }}">{{ $product['name'] }} · {{ $product['sku'] }} · {{ $product['stock'] }} in stock{{ $product['id'] === $item->product_id ? ' · Same product' : '' }}</option>
                            @endif
                        @endforeach
                    </select></div>
                    <div class="col-sm-3"><input class="form-control replacement-qty" data-field="quantity" type="number" min="1" step="1" value="1" aria-label="Replacement quantity" required></div>
                    <div class="col-sm-2"><button type="button" class="btn btn-outline-dark scan-replacement">Scan</button> <button type="button" class="btn btn-outline-danger remove-replacement">Remove</button></div>
                    <div class="small text-danger scan-error" role="status"></div>
                </div>
            </template>
            <div class="replacements"></div>
            <button type="button" class="btn btn-outline-dark add-replacement">Add replacement</button>
            <div class="small mt-2 line-status" role="status"></div>
        </div>
    </section>
    @endforeach
    <label class="form-label" for="reason">Reason (optional)</label>
    <input class="form-control mb-3" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}">
    <div class="card mb-3"><div class="card-body">
        <h5>Review exchange</h5><ul id="exchangeReview"></ul>
        <div id="exchangeStatus" role="status" class="mb-3"></div>
        <button class="btn btn-danger" id="submitBtn" disabled>Complete exchange</button>
        <a href="{{ route('exchange.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div></div>
</form>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('exchangeForm');
    const sections = [...form.querySelectorAll('.exchange-line')];
    const previous = @json(old('items', []));
    let submitting = false;
    let dirty = false;
    function add(section, item = null) {
        const row = section.querySelector('.replacement-template').content.firstElementChild.cloneNode(true);
        if (item) {
            row.querySelector('.replacement-product').value = item.product_id;
            row.querySelector('.replacement-qty').value = item.quantity;
        }
        section.querySelector('.replacements').appendChild(row);
    }
    function update() {
        let valid = true, total = 0, index = 0;
        const stock = {}, limits = {};
        const review = document.getElementById('exchangeReview');
        review.replaceChildren();
        sections.forEach(section => {
            const input = section.querySelector('.return-qty');
            const returned = Number(input.value);
            const selected = Number.isInteger(returned) && returned > 0;
            section.querySelector('.add-replacement').disabled = !selected;
            let matched = 0, complete = true;
            section.querySelectorAll('.replacement-row').forEach(row => {
                const select = row.querySelector('.replacement-product');
                const quantity = row.querySelector('.replacement-qty');
                row.querySelectorAll('[data-field]').forEach(field => {
                    field.disabled = !selected;
                    field.name = `items[${index}][${field.dataset.field}]`;
                });
                index++;
                if (!selected) return;
                const qty = Number(quantity.value);
                const option = select.selectedOptions[0];
                const available = Number(option?.dataset.stock || 0);
                quantity.max = available;
                if (!select.value || !Number.isInteger(qty) || qty < 1) complete = false;
                else {
                    matched += qty;
                    stock[select.value] = (stock[select.value] || 0) + qty;
                    limits[select.value] = available;
                    const li = document.createElement('li');
                    li.textContent = `${section.dataset.name} → ${option.textContent} × ${qty}`;
                    review.appendChild(li);
                }
            });
            const status = section.querySelector('.line-status');
            status.textContent = selected ? `${matched} replacement(s) selected for ${returned} returned item(s).` : 'Not selected for exchange.';
            const okay = !selected || (complete && matched === returned && input.checkValidity());
            status.className = `small mt-2 line-status ${okay ? 'text-success' : 'text-danger'}`;
            if (!okay || !input.checkValidity()) valid = false;
            if (selected) total += returned;
        });
        const insufficient = Object.keys(stock).some(id => stock[id] > limits[id]);
        valid = valid && total > 0 && !insufficient;
        document.getElementById('exchangeStatus').textContent = insufficient ? 'Combined replacement quantities exceed available stock.' : valid ? `${total} item(s) ready. One-for-one exchange; no payment or refund.` : 'Match every selected return quantity with eligible replacements.';
        document.getElementById('submitBtn').disabled = !valid;
    }
    sections.forEach(section => {
        Object.values(previous).filter(item => String(item.sale_item_id) === section.dataset.line).forEach(item => add(section, item));
    });
    form.addEventListener('input', () => { dirty = true; update(); });
    form.addEventListener('change', e => {
        const section = e.target.closest('.exchange-line');
        if (e.target.matches('.return-qty') && Number(e.target.value) > 0 && !section.querySelector('.replacement-row')) add(section);
        dirty = true;
        update();
    });
    form.addEventListener('click', e => {
        const section = e.target.closest('.exchange-line');
        if (e.target.closest('.scan-replacement')) {
            const row = e.target.closest('.replacement-row');
            InvenScan.open('Scan replacement item', code => {
                const select = row.querySelector('.replacement-product');
                const value = String(code).trim().toLowerCase();
                const option = [...select.options].find(option => option.value && [option.dataset.sku, option.dataset.barcode].some(code => code && code.toLowerCase() === value));
                row.querySelector('.scan-error').textContent = option ? '' : 'This item is not an eligible replacement for this receipt line.';
                if (option) { select.value = option.value; dirty = true; update(); }
            });
        }
        if (e.target.closest('.add-replacement')) { add(section); dirty = true; update(); }
        if (e.target.closest('.remove-replacement')) { e.target.closest('.replacement-row').remove(); dirty = true; update(); }
    });
    form.addEventListener('submit', e => {
        update();
        if (document.getElementById('submitBtn').disabled) { e.preventDefault(); return; }
        submitting = true;
        document.getElementById('submitBtn').disabled = true;
    });
    window.addEventListener('beforeunload', e => {
        if (dirty && !submitting && !window.invenSessionExpired) { e.preventDefault(); e.returnValue = ''; }
    });
    update();
});
</script>
@endif
<h5 class="mt-4">Recent exchanges</h5>
<div class="table-responsive"><table class="table"><thead><tr><th>When</th><th>Receipt</th><th>By</th><th>Reason</th><th>Actions</th></tr></thead><tbody>
@forelse($recent as $exchange)
<tr><td>{{ $exchange->created_at->format('M d, h:i A') }}</td><td>{{ $exchange->sale->receipt_no }}</td><td>{{ $exchange->user->name ?? '-' }}</td><td>{{ $exchange->reason }}</td><td><button type="button" class="btn btn-sm btn-outline-secondary" onclick="printSilently('{{ route('exchange.memo', $exchange) }}')">Print memo</button></td></tr>
@empty<tr><td colspan="5">No exchanges yet.</td></tr>@endforelse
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
