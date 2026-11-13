@extends('layouts.bootstrap')
@section('title', 'Products')

@section('content')
<style>
    /* Card Styles for Grid View */
    .product-grid-card { transition: transform .15s, box-shadow .15s; }
    .product-grid-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,.1); }
    .product-grid-card .img-wrap { height: 140px; overflow: hidden; border-top-left-radius: .375rem; border-top-right-radius: .375rem; background: var(--bs-secondary-bg); display: flex; align-items: center; justify-content: center; position: relative; }
    .product-grid-card .img-wrap img { width: 100%; height: 100%; object-fit: cover; }
    .product-grid-card .img-wrap .initial { font-size: 3rem; font-weight: bold; color: var(--bs-secondary-color); }
    
    /* Toggle Button Styles */
    .view-toggle .btn { border-color: #dee2e6; }
    .view-toggle .btn.active { background-color: #212529; color: white; border-color: #212529; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Products</h2>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary d-flex align-items-center gap-2" onclick="scanToRestock()">
            @include('partials.qr-icon', ['size' => 20]) Scan to Restock
        </button>
        <a href="{{ route('products.create') }}" class="btn btn-success">Add product</a>
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<!-- FILTER BAR & VIEW TOGGLE -->
<form method="GET" class="row g-2 mb-4 align-items-end">
    <div class="col-md-3">
        <label class="form-label small mb-1 text-muted">Search</label>
        <div class="input-group">
            <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="Product name or SKU">
            <button type="submit" class="btn btn-dark">Search</button>
        </div>
    </div>
    <div class="col-md-3">
        <label class="form-label small mb-1 text-muted">Main Category</label>
        <select name="main_cat" class="form-select" onchange="this.form.submit()">
            <option value="">All Main Categories</option>
            @foreach ($mainCategories as $main)
                <option value="{{ $main->id }}" @selected($mainCatId == $main->id)>{{ $main->category_name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label small mb-1 text-muted">Subcategory</label>
        <select name="sub_cat" class="form-select" onchange="this.form.submit()" @if(!$mainCatId || $subCategories->isEmpty()) disabled @endif>
            <option value="">All Subcategories</option>
            @foreach ($subCategories as $sub)
                <option value="{{ $sub->id }}" @selected($subCatId == $sub->id)>{{ $sub->category_name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary w-100">Clear Filters</a>
    </div>
    <div class="col-md-1 d-flex justify-content-end">
        <div class="btn-group view-toggle" role="group">
            <button type="button" class="btn btn-outline-dark active" id="btnListView" onclick="setView('list')" title="List View">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-list-ul" viewBox="0 0 16 16">
                  <path fill-rule="evenodd" d="M5 11.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m-3-1a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1m0 4a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1m0 4a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1"/>
                </svg>
            </button>
            <button type="button" class="btn btn-outline-dark" id="btnGridView" onclick="setView('grid')" title="Grid View">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-grid" viewBox="0 0 16 16">
                  <path d="M1 2.5A1.5 1.5 0 0 1 2.5 1h3A1.5 1.5 0 0 1 7 2.5v3A1.5 1.5 0 0 1 5.5 7h-3A1.5 1.5 0 0 1 1 5.5zM2.5 2a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5zm6.5.5A1.5 1.5 0 0 1 10.5 1h3A1.5 1.5 0 0 1 15 2.5v3A1.5 1.5 0 0 1 13.5 7h-3A1.5 1.5 0 0 1 9 5.5zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5zM1 10.5A1.5 1.5 0 0 1 2.5 9h3A1.5 1.5 0 0 1 7 10.5v3A1.5 1.5 0 0 1 5.5 15h-3A1.5 1.5 0 0 1 1 13.5zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5zm6.5.5A1.5 1.5 0 0 1 10.5 9h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 13.5zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5z"/>
                </svg>
            </button>
        </div>
    </div>
</form>

<!-- ========================================== -->
<!-- TABLE VIEW (Default)                       -->
<!-- ========================================== -->
<div class="card shadow-sm border-0" id="listView">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;"></th>
                    <th>Name</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td>
                            @if($product->image_url)
                                <img src="{{ $product->image_url }}" alt="img" class="rounded shadow-sm" style="width: 40px; height: 40px; object-fit: cover;">
                            @else
                                <div class="rounded bg-secondary text-white d-flex align-items-center justify-content-center fw-bold shadow-sm" style="width: 40px; height: 40px;">
                                    {{ strtoupper(substr($product->p_name, 0, 1)) }}
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">{{ $product->p_name }}</div>
                            <div class="text-muted small" style="font-family: monospace;">{{ $product->sku }}</div>
                        </td>
                        <td>
                            @if($product->category)
                                @if($product->category->parent)
                                    <div class="d-flex flex-column" style="line-height: 1.2;">
                                        <span class="text-muted" style="font-size: 0.75rem;">{{ $product->category->parent->category_name }}</span>
                                        <span class="fw-semibold" style="padding-left: 6px;">↳ {{ $product->category->category_name }}</span>
                                    </div>
                                @else
                                    <span class="fw-semibold">{{ $product->category->category_name }}</span>
                                @endif
                            @else
                                <span class="badge bg-light text-secondary border">Uncategorized</span>
                            @endif
                        </td>
                        <td class="fw-semibold">₱{{ number_format($product->selling_price, 2) }}</td>
                        <td>
                            {{ $product->p_quantity }} pcs
                            @if($product->p_quantity <= $product->reorder_level)
                                <span class="badge bg-danger ms-1">Low</span>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="d-flex gap-1 justify-content-end">
                                <!-- NEW: Restock Button -->
                                <button type="button" class="btn btn-sm btn-outline-success py-2 px-3" onclick="openRestockModal({{ $product->id }}, {{ \Illuminate\Support\Js::from($product->p_name) }}, {{ $product->p_quantity }}, {{ $product->reorder_level }})">Restock</button>
                                
                                <button type="button" class="btn btn-sm btn-outline-secondary py-2 px-3" onclick="openLabelModal({{ $product->id }})">Label</button>
                                <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline-primary py-2 px-3">Edit</a>
                                <form action="{{ route('products.destroy', $product) }}" method="POST" class="d-inline" data-confirm="Delete this product?" data-confirm-ok="Delete">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger py-2 px-3">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-5">
                            <div class="fs-1 mb-2"></div>
                            No products found.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- ========================================== -->
<!-- GRID VIEW                                  -->
<!-- ========================================== -->
<div class="row g-3 d-none" id="gridView">
    @forelse ($products as $product)
        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
            <div class="card product-grid-card h-100 border-0 shadow-sm">
                <div class="img-wrap position-relative">
                    @if($product->image_url)
                        <img src="{{ $product->image_url }}" alt="img">
                    @else
                        <div class="initial">{{ strtoupper(substr($product->p_name, 0, 1)) }}</div>
                    @endif
                    
                    @if($product->p_quantity <= $product->reorder_level)
                        <span class="position-absolute top-0 end-0 badge bg-danger m-2 rounded-pill shadow-sm">Low Stock</span>
                    @endif
                </div>
                <div class="card-body p-3 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <h6 class="fw-bold text-dark text-truncate mb-0" title="{{ $product->p_name }}">{{ $product->p_name }}</h6>
                    </div>
                    <div class="text-muted small mb-2" style="font-family: monospace;">{{ $product->sku }}</div>
                    
                    <div class="mb-3">
                        @if($product->category)
                            @if($product->category->parent)
                                <span class="text-muted small">{{ $product->category->parent->category_name }} ></span>
                                <span class="fw-semibold small">{{ $product->category->category_name }}</span>
                            @else
                                <span class="fw-semibold small">{{ $product->category->category_name }}</span>
                            @endif
                        @else
                            <span class="badge bg-light text-secondary border">Uncategorized</span>
                        @endif
                    </div>

                    <div class="mt-auto">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fs-5 fw-bold" style="color: var(--bs-primary);">₱{{ number_format($product->selling_price, 2) }}</span>
                            <span class="badge bg-light text-dark border fs-6">{{ $product->p_quantity }} pcs</span>
                        </div>
                        <div class="d-flex gap-1 flex-wrap">
                            <!-- NEW: Grid Restock Button -->
                            <button type="button" class="btn btn-sm btn-outline-success w-100 mb-1" onclick="openRestockModal({{ $product->id }}, {{ \Illuminate\Support\Js::from($product->p_name) }}, {{ $product->p_quantity }}, {{ $product->reorder_level }})">Restock</button>
                            
                            <button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1" onclick="openLabelModal({{ $product->id }})">Label</button>
                            <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline-primary flex-grow-1">Edit</a>
                            <form action="{{ route('products.destroy', $product) }}" method="POST" class="d-inline flex-grow-1" data-confirm="Delete this product?" data-confirm-ok="Delete">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">Del</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12 text-center text-muted py-5">
            <div class="fs-1 mb-2"></div>
            No products found.
        </div>
    @endforelse
</div>

<div class="mt-4">
    {{ $products->links() }}
</div>

<!-- QUICK RESTOCK MODAL -->
<div class="modal fade" id="restockModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="restockForm" class="modal-content">
            @csrf
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Quick Restock</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 mb-3" id="restockProductInfo"></div>
                
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Quantity to Add</label>
                        <input type="number" name="quantity" min="1" class="form-control form-control-lg text-center" placeholder="e.g. 5" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Low Stock Alert Level</label>
                        <input type="number" name="reorder_level" id="restockReorderLevel" @readonly(!auth()->user()->hasRole('admin')) min="0" class="form-control form-control-lg text-center" required>
                        <div class="form-text small text-center mt-1">Alert me when stock drops to this number.</div>
                    </div>
                </div>

                <label class="form-label mt-3 fw-semibold">Notes (Optional)</label>
                <input type="text" name="notes" class="form-control" placeholder="e.g. Supplier delivery, found in storage">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Add Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- LABEL MODAL (Kept from previous) -->
<div class="modal fade" id="labelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h6 class="modal-title mb-0">Print Label</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-center mb-4">
                    <div class="rounded p-3 text-center bg-white shadow-sm border" id="labelPreviewBox" style="width: 180px;">
                        <div id="lblName" class="fw-bold mb-1" style="font-size: 12px; text-transform: uppercase;">Product Name</div>
                        <div id="lblSvg" class="my-2 d-flex justify-content-center"></div>
                        <div id="lblPrice" class="fw-bold" style="font-size: 20px;">₱0.00</div>
                        <div id="lblSku" class="text-muted" style="font-size: 10px; font-family: monospace;">SKU</div>
                    </div>
                </div>
                <div class="d-flex justify-content-center gap-4 mb-4">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="toggleName" checked onchange="updateLabelPreview()" style="cursor: pointer;">
                        <label class="form-check-label small" for="toggleName">Name</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="togglePrice" checked onchange="updateLabelPreview()" style="cursor: pointer;">
                        <label class="form-check-label small" for="togglePrice">Price</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="toggleSku" checked onchange="updateLabelPreview()" style="cursor: pointer;">
                        <label class="form-check-label small" for="toggleSku">SKU</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" onclick="printLabel()">Print</button>
            </div>
        </div>
    </div>
</div>

<script>
    // --- VIEW TOGGLE LOGIC ---
    function setView(view) {
        const listView = document.getElementById('listView');
        const gridView = document.getElementById('gridView');
        const btnList = document.getElementById('btnListView');
        const btnGrid = document.getElementById('btnGridView');

        if (view === 'list') {
            listView.classList.remove('d-none');
            gridView.classList.add('d-none');
            btnList.classList.add('active');
            btnGrid.classList.remove('active');
            localStorage.setItem('productView', 'list');
        } else {
            listView.classList.add('d-none');
            gridView.classList.remove('d-none');
            btnGrid.classList.add('active');
            btnList.classList.remove('active');
            localStorage.setItem('productView', 'grid');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const savedView = localStorage.getItem('productView') || 'list';
        setView(savedView);
        const restockId = new URLSearchParams(location.search).get('restock');
        if (restockId) {
            fetch('/products/lookup?id=' + encodeURIComponent(restockId), {headers: {Accept: 'application/json'}})
                .then(async response => {
                    const product = await response.json();
                    if (!response.ok || product.error) throw new Error(product.error || 'Product not found.');
                    openRestockModal(product.id, product.p_name, product.p_quantity, product.reorder_level);
                }).catch(error => appAlert(error.message, 'Restock'));
        }

    });

    // --- RESTOCK LOGIC ---
    function scanToRestock() {
        InvenScan.open('Scan Product to Restock', code => {
            fetch(`/products/lookup?q=${encodeURIComponent(code)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.error) { appAlert(data.error, 'Not Found'); return; }
                    openRestockModal(data.id, data.p_name, data.p_quantity, data.reorder_level);
                })
                .catch(() => appAlert('Could not connect to the server.', 'Error'));
        });
    }

    // NEW: Function to open modal directly without scanning
    function openRestockModal(id, name, qty, reorder) {
        document.getElementById('restockForm').action = `/products/${id}/add-stock`;
        document.getElementById('restockProductInfo').textContent = `${name} — Current stock: ${qty} pcs`;
        document.getElementById('restockReorderLevel').value = reorder;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('restockModal')).show();
    }

    // --- LABEL LOGIC ---
    let currentLabelData = null;
    function openLabelModal(productId) {
        fetch(`/products/${productId}/label`)
            .then(res => res.json())
            .then(data => {
                currentLabelData = data;
                document.getElementById('lblName').textContent = data.name;
                document.getElementById('lblPrice').textContent = '₱' + data.price;
                document.getElementById('lblSku').textContent = data.sku;
                document.getElementById('lblSvg').innerHTML = data.svg;
                const svgElement = document.querySelector('#lblSvg svg');
                if (svgElement) { svgElement.style.width = '90px'; svgElement.style.height = '90px'; }
                document.getElementById('labelCopies').value = 1;
                updateLabelPreview();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('labelModal')).show();
            });
    }

    function updateLabelPreview() {
        document.getElementById('lblName').style.display = document.getElementById('toggleName').checked ? 'block' : 'none';
        document.getElementById('lblPrice').style.display = document.getElementById('togglePrice').checked ? 'block' : 'none';
        document.getElementById('lblSku').style.display = document.getElementById('toggleSku').checked ? 'block' : 'none';
    }

    function printLabel() {
        if (!currentLabelData) return;
        const copies = parseInt(document.getElementById('labelCopies').value) || 1;
        const labelHtml = `
            <div class="label-item">
                <div class="name" style="display: ${document.getElementById('toggleName').checked ? 'block' : 'none'}">${currentLabelData.name}</div>
                <div class="svg-wrap">${currentLabelData.svg}</div>
                <div class="price" style="display: ${document.getElementById('togglePrice').checked ? 'block' : 'none'}">₱${currentLabelData.price}</div>
                <div class="sku" style="display: ${document.getElementById('toggleSku').checked ? 'block' : 'none'}">${currentLabelData.sku}</div>
            </div>
        `;
        const iframe = document.createElement('iframe');
        iframe.style.position = 'absolute';
        iframe.style.width = '0px';
        iframe.style.height = '0px';
        iframe.style.border = 'none';
        document.body.appendChild(iframe);
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(`
            <html>
            <head>
                <title>Print Labels</title>
                <style>
                    @page { size: A4 portrait; margin: 10mm; }
                    body { font-family: Arial, sans-serif; margin: 0; padding: 0; }
                    .label-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 3mm; width: 100%; }
                    .label-item { border: 1px solid #eee; border-radius: 3px; padding: 3mm 1mm; text-align: center; display: flex; flex-direction: column; justify-content: center; align-items: center; page-break-inside: avoid; box-sizing: border-box; }
                    .name { font-size: 9pt; font-weight: bold; text-transform: uppercase; margin-bottom: 1mm; line-height: 1.1; }
                    .price { font-size: 13pt; font-weight: bold; margin-top: 1mm; }
                    .sku { font-size: 7pt; font-family: monospace; color: #333; }
                    svg { width: 20mm; height: 20mm; display: block; }
                </style>
            </head>
            <body>
                <div class="label-grid" id="grid"></div>
                <script>
                    const count = ${copies};
                    const html = \`${labelHtml}\`;
                    const grid = document.getElementById('grid');
                    for(let i=0; i<count; i++) { grid.innerHTML += html; }
                <\/script>
            </body>
            </html>
        `);
        doc.close();
        setTimeout(() => {
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
            setTimeout(() => document.body.removeChild(iframe), 1000);
        }, 400); 
    }
</script>
@endsection