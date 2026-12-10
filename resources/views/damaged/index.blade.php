@extends('layouts.bootstrap')
@section('title', 'Damaged & Pulled Items')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">Damaged & Pulled Items</h2>
    <p class="text-muted mb-0">Record items that are damaged, lost, or need to be removed from the floor.</p>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

@role('admin')
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Damage record lists">
    <a class="btn {{ ! $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route('damaged.index') }}">Current</a>
    <a class="btn {{ $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route('damaged.index', ['tab' => 'archive']) }}">Archive</a>
</nav>
<p class="small text-muted">Archiving only hides the record from this list. Restoring does not undo damage, return items to stock, or reverse an approved stock removal.</p>
@endrole

<div class="card mb-4 shadow-sm border-0 {{ $archived ? 'd-none' : '' }}"><div class="card-body">
    
    <div class="mb-4 bg-light p-2 rounded border">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" id="isNewProduct" data-change="product-mode">
            <label class="form-check-label fw-semibold" for="isNewProduct">
                This is a brand new item (Not yet in the system)
            </label>
        </div>
    </div>

    <form data-review="damage" data-review-title="Submit damaged item report?" data-review-message="{{ auth()->user()->hasRole('admin') ? 'This will record the damaged items and apply the selected stock action.' : 'This will record the report. Any stock deduction requires administrator approval.' }}" data-review-ok="Submit report" data-review-class="btn-success" data-unsaved="damaged-stock entry" method="POST" action="{{ route('damaged.store') }}" class="row g-3">
        @csrf
        
        <!-- EXISTING PRODUCT -->
        <div class="col-md-4" id="existingProductWrapper">
            <label for="productSelect" class="form-label small mb-1 fw-semibold">Product</label>
            <div class="input-group">
                <select name="product_id" id="productSelect" class="form-select @error('product_id') is-invalid @enderror">
                    <option value="">Choose a product...</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" data-stock="{{ $p->p_quantity }}" data-sku="{{ $p->sku }}" data-barcode="{{ $p->barcode }}" {{ old('product_id') == $p->id ? 'selected' : '' }}>
                            {{ $p->p_name }} ({{ $p->p_quantity }} in stock)
                        </option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-dark" data-action="scan-product" aria-label="Scan product QR code" title="Scan product QR code">
                    @include('partials.qr-icon', ['size' => 20])
                </button>
            </div>
            @error('product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <!-- NEW PRODUCT INPUTS (Name & Category) -->
        <div class="col-md-4 d-none" id="newProductWrapper">
            <label for="newProductInput" class="form-label small mb-1 fw-semibold">New Product Name</label>
            <input type="text" name="new_product_name" id="newProductInput" class="form-control @error('new_product_name') is-invalid @enderror" placeholder="Type name here...">
            @error('new_product_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-4 d-none" id="newProductCategoryWrapper">
            <label for="newProductCategory" class="form-label small mb-1 fw-semibold">Category</label>
            <select id="newProductCategory" name="new_product_category_id" class="form-select">
                <option value="">None</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('new_product_category_id') == $category->id)>{{ $category->category_name }}</option>
                @endforeach
            </select>
        </div>
        
        <div class="col-md-2">
            <label for="field-damaged-index-quantity-1" class="form-label small mb-1 fw-semibold">Quantity</label>
            <input id="field-damaged-index-quantity-1" type="number" name="quantity" min="1" value="{{ old('quantity') }}"
                   class="form-control @error('quantity') is-invalid @enderror" required>
            <div id="stockIndicator" class="form-text mt-1 text-primary fw-bold view-display-none" ></div>
            @error('quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        
        <div class="col-md-3">
            <label for="field-damaged-index-received_date-2" class="form-label small mb-1 fw-semibold">Date</label>
            <input id="field-damaged-index-received_date-2" type="date" name="received_date" value="{{ old('received_date', now()->toDateString()) }}"
                   max="{{ now()->toDateString() }}"
                   class="form-control @error('received_date') is-invalid @enderror" required>
            @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-3">
            <label for="reasonSelect" class="form-label small mb-1 fw-semibold">Reason</label>
            <select name="reason" id="reasonSelect" class="form-select" data-change="damage-reason">
                <!-- Added classes to filter via JS later -->
                <option value="Defective on Arrival" class="reason-new" {{ old('reason') == 'Defective on Arrival' ? 'selected' : '' }}>Defective on Arrival</option>
                <option value="Torn" class="reason-existing" {{ old('reason') == 'Torn' ? 'selected' : '' }}>Torn / Ripped</option>
                <option value="Stained" class="reason-existing" {{ old('reason') == 'Stained' ? 'selected' : '' }}>Stained / Dirty</option>
                <option value="Broken Zipper" class="reason-existing" {{ old('reason') == 'Broken Zipper' ? 'selected' : '' }}>Broken Zipper/Button</option>
                <option value="Lost" class="reason-existing" {{ old('reason') == 'Lost' ? 'selected' : '' }}>Lost / Stolen</option>
                <option value="Return to Supplier" class="reason-new" {{ old('reason') == 'Return to Supplier' ? 'selected' : '' }}>Return to Supplier</option>
                <option value="Other" {{ old('reason') == 'Other' ? 'selected' : '' }}>Other...</option>
            </select>
        </div>

        <div class="col-md-4 d-none" id="customReasonWrapper">
            <label for="customReasonInput" class="form-label small mb-1 fw-semibold">Please specify</label>
            <input type="text" name="custom_reason" id="customReasonInput" value="{{ old('custom_reason') }}" class="form-control" placeholder="Type custom reason here...">
        </div>

        <div class="col-md-4" id="stockActionWrapper">
            <label for="stockActionSelect" class="form-label small mb-1 fw-semibold">Stock Action</label>
            <select name="stock_action" id="stockActionSelect" class="form-select @error('stock_action') is-invalid @enderror" required>
                <option value="deduct" class="action-existing" {{ old('stock_action') == 'deduct' ? 'selected' : '' }}>Deduct from stock</option>
                <option value="log_only" class="action-new" {{ old('stock_action') == 'log_only' ? 'selected' : '' }}>Log as defect only</option>
            </select>
            @error('stock_action') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-4">
            <label for="field-damaged-index-notes-3" class="form-label small mb-1 fw-semibold">Notes (Optional)</label>
            <input id="field-damaged-index-notes-3" name="notes" maxlength="200" value="{{ old('notes') }}" class="form-control" placeholder="e.g. found in storage room">
        </div>

        <div class="col-12 mt-3">
            <button class="btn btn-success px-4">Save Record</button>
        </div>
    </form>
</div></div>


<div class="card shadow-sm border-0">
    <p class="sc-table-hint px-3 pt-3">Swipe or scroll the table to see all columns and actions.</p>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Damage records table">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th class="text-center">Qty</th>
                    <th>Reason</th>
                    <th>Remarks</th>
                    <th>Status</th>
                    <th>Recorded by</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>{{ $item->received_date->format('M d, Y') }}</td>
                        <td class="fw-semibold">{{ $item->product?->p_name ?? '-' }}</td>
                        <td class="text-center">{{ $item->quantity }}</td>
                        <td>{{ $item->reason ?: '-' }}</td>
                        <td style="overflow-wrap: anywhere; white-space: pre-wrap; min-width: 10rem;">{{ $item->notes ?? '—' }}</td>
                        <td>
                            @if($item->status === 'deducted')
                                <span class="badge bg-danger">Removed from Stock</span>
                            @elseif($item->status === 'pending')
                                <span class="badge bg-warning text-dark">Pending Approval</span>
                            @elseif($item->status === 'rejected')
                                <span class="badge bg-secondary">Removal Rejected</span>
                            @else
                                <span class="badge bg-secondary">Logged Only</span>
                            @endif
                        </td>
                        <td>{{ $item->user?->name ?? '-' }}</td>
                        <td class="text-end">
                            @role('admin')
                            <form action="{{ route($archived ? 'damaged.restore' : 'damaged.archive', $item->id) }}" method="POST" class="d-inline" data-confirm="{{ $archived ? 'Restore this record to the Current tab?' : 'Archive this record? Stock will not change.' }}" data-confirm-ok="{{ $archived ? 'Restore' : 'Archive' }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-danger" @disabled(! $archived && $item->status === 'pending')>{{ $archived ? 'Restore' : 'Archive' }}</button>
                            </form>
                            @endrole
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No damaged items recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">
    {{ $items->links() }}
</div>

<script src="{{ asset('js/frontend/damaged.js') }}"></script>
@endsection
