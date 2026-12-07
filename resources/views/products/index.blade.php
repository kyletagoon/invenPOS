@extends('layouts.bootstrap')
@section('title', 'Inventory')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/products-index.css') }}">

<div class="d-flex justify-content-between align-items-center mb-3">
    <div><div class="sc-eyebrow">Catalog</div><h2 class="mb-1">Inventory</h2><p class="text-muted mb-0">Manage products, pricing, and stock availability.</p></div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary d-flex align-items-center gap-2" data-action="scan-restock">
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

<div class="sc-inventory-summary" aria-label="Inventory summary">
    <div><span>Matching products</span><strong>{{ number_format($products->total()) }}</strong></div>
    <div><span>Stock units · this page</span><strong>{{ number_format($products->getCollection()->sum('p_quantity')) }}</strong></div>
    <div><span>Low stock · this page</span><strong>{{ $products->getCollection()->filter(fn ($p) => $p->p_quantity <= $p->reorder_level)->count() }}</strong></div>
    <div><span>Out of stock · this page</span><strong>{{ $products->getCollection()->where('p_quantity', 0)->count() }}</strong></div>
</div>

<!-- FILTER BAR & VIEW TOGGLE -->
<form method="GET" class="row g-2 mb-4 align-items-end sc-filter-bar">
    <div class="col-md-3">
        <label class="form-label small mb-1 text-muted">Search</label>
        <div class="input-group">
            <input type="text" name="q" value="{{ $q }}" class="form-control" placeholder="Product name or SKU">
            <button type="submit" class="btn btn-dark">Search</button>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label small mb-1 text-muted">Category</label>
        <select name="category_id" class="form-select" data-change="submit">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($categoryId == $category->id)>{{ $category->category_name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary w-100">Clear Filters</a>
    </div>
    <div class="col-md-1 d-flex justify-content-end">
        <div class="btn-group view-toggle" role="group">
            <button type="button" class="btn btn-outline-dark active" id="btnListView" data-action="product-view" data-view="list" title="List View">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-list-ul" viewBox="0 0 16 16">
                  <path fill-rule="evenodd" d="M5 11.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5m-3-1a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1m0 4a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1m0 4a.5.5 0 1 0 0 1 .5.5 0 0 0 0-1"/>
                </svg>
            </button>
            <button type="button" class="btn btn-outline-dark" id="btnGridView" data-action="product-view" data-view="grid" title="Grid View">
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
                    <th  class="view-width-50px"></th>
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
                                <img src="{{ $product->image_url }}" alt="{{ $product->p_name }}" class="rounded shadow-sm view-width-40px-height-40px-object-fit-cover" >
                            @else
                                <div class="rounded bg-secondary text-white d-flex align-items-center justify-content-center fw-bold shadow-sm view-width-40px-height-40px" >
                                    {{ strtoupper(substr($product->p_name, 0, 1)) }}
                                </div>
                            @endif
                        </td>
                        <td>
                            <div class="fw-semibold text-dark">{{ $product->p_name }}</div>
                            <div class="text-muted small view-font-family-monospace" >{{ $product->sku }}</div>
                        </td>
                        <td>
                            @if($product->category)
                                {{ $product->category->category_name }}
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
                            <div class="d-flex gap-1 justify-content-end flex-wrap">
                                <!-- NEW: Restock Button -->
                                <button type="button" class="btn btn-sm btn-outline-success py-2 px-3" data-action="restock" data-product-id="{{ $product->id }}" data-product-name="{{ $product->p_name }}" data-quantity="{{ $product->p_quantity }}" data-reorder="{{ $product->reorder_level }}">Restock</button>
                                
                                <button type="button" class="btn btn-sm btn-outline-secondary py-2 px-3" data-action="product-label" data-product-id="{{ $product->id }}">Label</button>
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
                        <img src="{{ $product->image_url }}" alt="{{ $product->p_name }}">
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
                    <div class="text-muted small mb-2 view-font-family-monospace" >{{ $product->sku }}</div>
                    
                    <div class="mb-3">
                        @if($product->category)

                        @else
                            <span class="badge bg-light text-secondary border">Uncategorized</span>
                        @endif
                    </div>

                    <div class="mt-auto">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="fs-5 fw-bold view-color-var-bs-primary" >₱{{ number_format($product->selling_price, 2) }}</span>
                            <span class="badge bg-light text-dark border fs-6">{{ $product->p_quantity }} pcs</span>
                        </div>
                        <div class="d-flex gap-1 flex-wrap">
                            <!-- NEW: Grid Restock Button -->
                            <button type="button" class="btn btn-sm btn-outline-success w-100 mb-1" data-action="restock" data-product-id="{{ $product->id }}" data-product-name="{{ $product->p_name }}" data-quantity="{{ $product->p_quantity }}" data-reorder="{{ $product->reorder_level }}">Restock</button>
                            
                            <button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1" data-action="product-label" data-product-id="{{ $product->id }}">Label</button>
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
        <form data-unsaved="restock entry" method="POST" id="restockForm" class="modal-content">
            @csrf
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Quick Restock</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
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
                <button type="submit" class="btn btn-primary">{{ auth()->user()->hasRole('admin') ? 'Add Stock' : 'Request Stock' }}</button>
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
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-center mb-4">
                    <div class="rounded p-3 text-center bg-white shadow-sm border view-width-180px" id="labelPreviewBox" >
                        <div id="lblName" class="fw-bold mb-1 view-font-size-12px-text-transform-uppercase" >Product Name</div>
                        <div id="lblSvg" class="my-2 d-flex justify-content-center"></div>
                        <div id="lblPrice" class="fw-bold view-font-size-20px" >₱0.00</div>
                        <div id="lblSku" class="text-muted view-font-size-10px-font-family-monospace" >SKU</div>
                    </div>
                </div>
                <div class="d-flex justify-content-center gap-4 mb-4">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input view-cursor-pointer" type="checkbox" id="toggleName" checked data-change="label-preview" >
                        <label class="form-check-label small" for="toggleName">Name</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input view-cursor-pointer" type="checkbox" id="togglePrice" checked data-change="label-preview" >
                        <label class="form-check-label small" for="togglePrice">Price</label>
                    </div>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input view-cursor-pointer" type="checkbox" id="toggleSku" checked data-change="label-preview" >
                        <label class="form-check-label small" for="toggleSku">SKU</label>
                    </div>
                </div>
                <div class="mx-auto view-max-width-180px" >
                    <label for="labelCopies" class="form-label small">Number of labels</label>
                    <input id="labelCopies" type="number" class="form-control" value="1" min="1" step="1" required>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" data-action="print-label">Print</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/frontend/products.js') }}"></script>
@endsection
