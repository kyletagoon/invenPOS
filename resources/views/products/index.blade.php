@extends('layouts.bootstrap')
@section('title', 'Products')

@section('content')
<style>
    /* Labels as printed */
    #printArea { display: none; grid-template-columns: repeat(auto-fill, 40mm); gap: 3mm; }
    .lbl { width: 40mm; padding: 2mm; border: 1px dashed #999; text-align: center; font-family: Arial, Helvetica, sans-serif; break-inside: avoid; background: #fff; }
    .lbl svg { width: 34mm; height: 34mm; }
    .lbl .n { font-size: 11px; font-weight: bold; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
    .lbl .p { font-size: 14px; font-weight: bold; }
    .lbl .s { font-size: 10px; color: #444; }

    /* Label preview in the window */
    .lbl-stage { background: radial-gradient(circle at 50% 40%, #ffffff 0%, #eeebe4 100%); border-radius: 12px; padding: 28px 12px; }
    .lbl-prev { width: 210px; margin: 0 auto; padding: 16px 12px; background: #fff; border: 2px dashed #b9b2a5; border-radius: 10px;
                text-align: center; font-family: Arial, Helvetica, sans-serif; box-shadow: 0 6px 18px rgba(0,0,0,.10); position: relative; }
    .lbl-prev svg { width: 150px; height: 150px; display: block; margin: 0 auto; }
    .lbl-prev .n { font-size: 15px; font-weight: 700; line-height: 1.2; margin-top: 8px; }
    .lbl-prev .p { font-size: 22px; font-weight: 700; margin-top: 2px; }
    .lbl-prev .s { font-size: 12px; color: #555; margin-top: 2px; letter-spacing: .5px; }
    .lbl-count { position: absolute; top: -12px; right: -12px; }

    @media print {
        @page { size: A4; margin: 8mm; }
        body { background: #fff !important; }
        body > *:not(#printArea) { display: none !important; }
        #printArea { display: grid !important; }
    }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Products</h2>
    <a href="{{ route('products.create') }}" class="btn btn-success">Add product</a>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<form method="GET" action="{{ route('products.index') }}" class="row g-2 mb-3" id="filterForm">
    <div class="col-md-7">
        <div class="input-group">
            <input type="text" name="q" id="searchBox" class="form-control" value="{{ request('q') }}"
                   placeholder="Search by name or SKU" autocomplete="off">
            <button type="button" class="btn btn-dark px-3" id="scanBtn" aria-label="Scan product QR code" title="Scan product QR code">
                @include('partials.qr-icon', ['size' => 22])
            </button>
        </div>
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
                              data-confirm="Delete this product?" data-confirm-ok="Delete">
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
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0">Print label</h5>
                    <div class="small text-muted" id="lblProduct"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="lbl-stage mb-3">
                    <div id="labelPreview"></div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="small text-muted mb-1">Copies</div>
                        <div class="input-group" style="width:150px">
                            <button type="button" class="btn btn-outline-secondary" id="lblMinus">−</button>
                            <input type="number" id="lblCopies" min="1" max="60" value="1" class="form-control text-center">
                            <button type="button" class="btn btn-outline-secondary" id="lblPlus">+</button>
                        </div>
                    </div>

                    <div>
                        <div class="small text-muted mb-1">Show on label</div>
                        <div class="d-flex gap-3">
                            <div class="form-check form-switch mb-0"><input class="form-check-input lbl-opt" type="checkbox" role="switch" id="optPrice"><label class="form-check-label" for="optPrice">Price</label></div>
                            <div class="form-check form-switch mb-0"><input class="form-check-input lbl-opt" type="checkbox" role="switch" id="optName"><label class="form-check-label" for="optName">Name</label></div>
                            <div class="form-check form-switch mb-0"><input class="form-check-input lbl-opt" type="checkbox" role="switch" id="optSku"><label class="form-check-label" for="optSku">SKU</label></div>
                        </div>
                    </div>
                </div>

                <p class="text-muted small mt-3 mb-0">
                    Labels are about 4 cm wide. Print on sticker paper or plain paper and cut along the dashed lines.
                    The QR code holds the SKU only.
                </p>
            </div>

            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-dark px-4" id="lblPrint">Print</button>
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

        function copies() {
            const n = parseInt($('lblCopies').value) || 1;
            return Math.max(1, Math.min(n, 60));
        }

        function labelHtml(cls) {
            let h = '<div class="' + cls + '">' + label.svg;
            if ($('optName').checked)  h += '<div class="n">' + esc(label.name) + '</div>';
            if ($('optPrice').checked) h += '<div class="p">₱' + esc(label.price) + '</div>';
            if ($('optSku').checked)   h += '<div class="s">' + esc(label.sku) + '</div>';
            return h + '</div>';
        }

        function render() {
            if (!label) return;
            const n = copies();
            $('labelPreview').innerHTML = labelHtml('lbl-prev');
            const prev = $('labelPreview').firstElementChild;
            if (n > 1) {
                const badge = document.createElement('span');
                badge.className = 'badge rounded-pill bg-dark lbl-count fs-6';
                badge.textContent = '×' + n;
                prev.appendChild(badge);
            }
            $('lblPrint').textContent = 'Print ' + n + (n === 1 ? ' label' : ' labels');
        }

        document.querySelectorAll('.label-btn').forEach(btn => btn.addEventListener('click', async () => {
            try {
                const res = await fetch(btn.dataset.url, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error();
                label = await res.json();
            } catch (e) {
                appAlert('Could not load the label. Please try again.', 'Label error');
                return;
            }
            $('lblProduct').textContent = label.name + ' · ' + label.sku;
            $('lblCopies').value = 1;
            render();
            bootstrap.Modal.getOrCreateInstance($('labelModal')).show();
        }));

        $('lblCopies').addEventListener('input', render);
        $('lblMinus').addEventListener('click', () => { $('lblCopies').value = Math.max(1, copies() - 1); render(); });
        $('lblPlus').addEventListener('click', () => { $('lblCopies').value = Math.min(60, copies() + 1); render(); });
        document.querySelectorAll('.lbl-opt').forEach(c => c.addEventListener('change', render));

        // Print from a plain area outside the window, so only the labels are printed
        $('lblPrint').addEventListener('click', () => {
            if (!label) return;
            let area = $('printArea');
            if (!area) {
                area = document.createElement('div');
                area.id = 'printArea';
                document.body.appendChild(area);
            }
            area.innerHTML = Array(copies()).fill(labelHtml('lbl')).join('');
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
                    appAlert('Could not look up that code. Check the connection and try again.', 'Lookup failed');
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