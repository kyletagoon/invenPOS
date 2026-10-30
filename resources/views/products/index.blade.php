@extends('layouts.bootstrap')
@section('title', 'Products')

@section('content')
<style>
    #labelSheet, #printArea { display: grid; grid-template-columns: repeat(auto-fill, 40mm); gap: 3mm; }
    #printArea { display: none; }
    .lbl { width: 40mm; padding: 2mm; border: 1px dashed #999; text-align: center; font-family: Arial, Helvetica, sans-serif; break-inside: avoid; background: #fff; }
    .lbl svg { width: 34mm; height: 34mm; }
    .lbl .n { font-size: 11px; font-weight: bold; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
    .lbl .p { font-size: 14px; font-weight: bold; }
    .lbl .s { font-size: 10px; color: #444; }
    @media print {
        @page { size: A4; margin: 8mm; }
        body { background: #fff !important; }
        body > *:not(#printArea) { display: none !important; }
        #printArea { display: grid !important; }
    }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Products</h2>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-dark" id="scanBtn">Scan QR</button>
        <a href="{{ route('products.create') }}" class="btn btn-success">Add product</a>
    </div>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<form method="GET" action="{{ route('products.index') }}" class="row g-2 mb-3" id="filterForm">
    <div class="col-md-7">
        <input type="text" name="q" id="searchBox" class="form-control" value="{{ request('q') }}"
               placeholder="Search name, SKU, barcode" autocomplete="off">
    </div>
    <div class="col-md-5">
        <select name="category" class="form-select" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->category_name }}</option>
            @endforeach
        </select>
    </div>
</form>

<table class="table table-striped align-middle">
    <thead>
        <tr><th style="width:70px"></th><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr>
    </thead>
    <tbody>
        @forelse ($products as $product)
            <tr>
                <td>
                    @if ($product->image_url)
                        <img src="{{ $product->image_url }}" alt="" class="rounded"
                             style="width:52px;height:52px;object-fit:cover">
                    @else
                        <div class="rounded d-flex align-items-center justify-content-center fw-bold"
                             style="width:52px;height:52px;background:#E7E2D8;color:#8a8173">
                            {{ strtoupper(mb_substr($product->p_name, 0, 1)) }}
                        </div>
                    @endif
                </td>
                <td>
                    <div class="fw-semibold">{{ $product->p_name }}</div>
                    <div class="small text-muted">{{ $product->sku }}</div>
                </td>
                <td>{{ $product->category?->category_name ?? '-' }}</td>
                <td>₱{{ number_format($product->selling_price, 2) }}</td>
                <td>
                    {{ $product->p_quantity }} {{ $product->p_quantity == 1 ? 'pc' : 'pcs' }}
                    @if ($product->p_quantity <= $product->reorder_level)
                        <span class="badge bg-danger">{{ $product->p_quantity < 1 ? 'Out' : 'Low' }}</span>
                    @endif
                </td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary label-btn"
                            data-url="{{ route('products.label', $product) }}">Label</button>
                    <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                    @role('admin')
                        <form method="POST" action="{{ route('products.destroy', $product) }}" class="d-inline"
                              onsubmit="return confirm('Delete this product?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    @endrole
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted">No products found.</td></tr>
        @endforelse
    </tbody>
</table>

{{ $products->links() }}

{{-- Label window --}}
<div class="modal fade" id="labelModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Print label</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <label class="mb-0" for="lblCopies">Copies</label>
                        <input type="number" id="lblCopies" min="1" max="60" value="1" class="form-control" style="width:90px">
                    </div>
                    <div class="form-check mb-0"><input class="form-check-input lbl-opt" type="checkbox" id="optPrice"><label class="form-check-label" for="optPrice">Price</label></div>
                    <div class="form-check mb-0"><input class="form-check-input lbl-opt" type="checkbox" id="optName"><label class="form-check-label" for="optName">Name</label></div>
                    <div class="form-check mb-0"><input class="form-check-input lbl-opt" type="checkbox" id="optSku"><label class="form-check-label" for="optSku">SKU number</label></div>
                </div>
                <div class="border rounded bg-light p-2" style="max-height:340px;overflow-y:auto">
                    <div id="labelSheet"></div>
                </div>
                <p class="text-muted small mt-2 mb-0">Print on sticker paper or plain paper and cut along the dashed lines. The QR code holds the SKU only.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-dark" id="lblPrint">Print</button>
            </div>
        </div>
    </div>
</div>

{{-- Result of a scan --}}
<div class="modal fade" id="scanResultModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div id="resFound" class="d-none">
                <form method="POST" id="addStockForm" action="#">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Add stock</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex gap-3 align-items-center mb-3">
                            <img id="resImg" alt="" class="rounded d-none" style="width:64px;height:64px;object-fit:cover">
                            <div>
                                <div class="fw-semibold" id="resName"></div>
                                <div class="small text-muted" id="resSku"></div>
                                <div class="small">In stock: <strong id="resQty"></strong></div>
                            </div>
                        </div>
                        <label class="form-label">How many pieces to add?</label>
                        <input type="number" name="quantity" id="resAddQty" min="1" max="1000" value="1" class="form-control" required>
                        @unlessrole('admin')
                            <div class="form-text text-warning-emphasis">An admin must approve this before the stock changes.</div>
                        @endunlessrole
                    </div>
                    <div class="modal-footer">
                        <a id="resEdit" href="#" class="btn btn-outline-secondary">Edit product</a>
                        <button type="submit" class="btn btn-success">Add stock</button>
                    </div>
                </form>
            </div>

            <div id="resMissing" class="d-none">
                <div class="modal-header">
                    <h5 class="modal-title">New product?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    No product has the code <strong id="resCode"></strong>.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <a id="resNew" href="#" class="btn btn-success">Add as new product</a>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    // Search as you type: wait a moment after the last key, then reload the list.
    (function () {
        const box = document.getElementById('searchBox');
        const form = document.getElementById('filterForm');
        let timer;
        box.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => form.submit(), 500);
        });
        // Keep typing where you left off after the page reloads
        if (box.value) { box.focus(); box.setSelectionRange(box.value.length, box.value.length); }
    })();

    // Label window
    (function () {
        const $ = id => document.getElementById(id);
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        let label = null;

        function labelHtml() {
            let h = '<div class="lbl">' + label.svg;
            if ($('optName').checked)  h += '<div class="n">' + esc(label.name) + '</div>';
            if ($('optPrice').checked) h += '<div class="p">₱' + esc(label.price) + '</div>';
            if ($('optSku').checked)   h += '<div class="s">' + esc(label.sku) + '</div>';
            return h + '</div>';
        }

        function render() {
            if (!label) return;
            let n = parseInt($('lblCopies').value) || 1;
            n = Math.max(1, Math.min(n, 60));
            $('labelSheet').innerHTML = Array(n).fill(labelHtml()).join('');
        }

        document.querySelectorAll('.label-btn').forEach(btn => btn.addEventListener('click', async () => {
            try {
                const res = await fetch(btn.dataset.url, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error();
                label = await res.json();
            } catch (e) {
                alert('Could not load the label. Please try again.');
                return;
            }
            $('lblCopies').value = 1;
            render();
            bootstrap.Modal.getOrCreateInstance($('labelModal')).show();
        }));

        $('lblCopies').addEventListener('input', render);
        document.querySelectorAll('.lbl-opt').forEach(c => c.addEventListener('change', render));

        // Print from a plain area outside the window, so only the labels are printed
        $('lblPrint').addEventListener('click', () => {
            let area = $('printArea');
            if (!area) {
                area = document.createElement('div');
                area.id = 'printArea';
                document.body.appendChild(area);
            }
            area.innerHTML = $('labelSheet').innerHTML;
            window.print();
        });
    })();

    // Scan a QR code: add stock to a known product, or start a new one
    (function () {
        const LOOKUP = @json(route('products.lookup'));
        const CREATE = @json(route('products.create'));
        const $ = id => document.getElementById(id);
        const modalEl = $('scanResultModal');

        $('scanBtn').addEventListener('click', () => {
            InvenScan.open('Scan the item QR code', async code => {
                let d;
                try {
                    const res = await fetch(LOOKUP + '?code=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } });
                    d = await res.json();
                } catch (e) {
                    alert('Could not look up that code. Check the connection and try again.');
                    return;
                }

                $('resFound').classList.toggle('d-none', !d.found);
                $('resMissing').classList.toggle('d-none', d.found);

                if (d.found) {
                    const p = d.product;
                    $('addStockForm').action = p.add_url;
                    $('resName').textContent = p.name;
                    $('resSku').textContent = p.sku || '';
                    $('resQty').textContent = p.quantity + (p.quantity === 1 ? ' pc' : ' pcs');
                    $('resEdit').href = p.edit_url;
                    $('resAddQty').value = 1;
                    const img = $('resImg');
                    if (p.image) { img.src = p.image; img.classList.remove('d-none'); } else { img.classList.add('d-none'); }
                } else {
                    $('resCode').textContent = d.code;
                    $('resNew').href = CREATE + '?sku=' + encodeURIComponent(d.code);
                }

                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
        });

        modalEl.addEventListener('shown.bs.modal', () => {
            if (!$('resFound').classList.contains('d-none')) { $('resAddQty').focus(); $('resAddQty').select(); }
        });
    })();
</script>
@endsection