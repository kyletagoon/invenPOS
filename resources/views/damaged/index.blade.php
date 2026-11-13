@extends('layouts.bootstrap')
@section('title', 'Damaged & Pulled Items')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">Damaged & Pulled Items</h2>
    <p class="text-muted mb-0">Record items that are damaged, lost, or need to be removed from the floor.</p>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

<div class="card mb-4 shadow-sm border-0"><div class="card-body">
    
    <div class="mb-4 bg-light p-2 rounded border">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" id="isNewProduct" onchange="toggleProductMode()">
            <label class="form-check-label fw-semibold" for="isNewProduct">
                This is a brand new item (Not yet in the system)
            </label>
        </div>
    </div>

    <form method="POST" action="{{ route('damaged.store') }}" class="row g-3">
        @csrf
        
        <!-- EXISTING PRODUCT -->
        <div class="col-md-4" id="existingProductWrapper">
            <label class="form-label small mb-1 fw-semibold">Product</label>
            <div class="input-group">
                <select name="product_id" id="productSelect" class="form-select @error('product_id') is-invalid @enderror">
                    <option value="">Choose a product...</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" data-stock="{{ $p->p_quantity }}" {{ old('product_id') == $p->id ? 'selected' : '' }}>
                            {{ $p->p_name }} ({{ $p->p_quantity }} in stock)
                        </option>
                    @endforeach
                </select>
                <button type="button" class="btn btn-dark" onclick="scanProduct()" title="Scan Barcode/QR">
                    @include('partials.qr-icon', ['size' => 20])
                </button>
            </div>
            @error('product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <!-- NEW PRODUCT INPUTS (Name & Category) -->
        <div class="col-md-4 d-none" id="newProductWrapper">
            <label class="form-label small mb-1 fw-semibold">New Product Name</label>
            <input type="text" name="new_product_name" id="newProductInput" class="form-control @error('new_product_name') is-invalid @enderror" placeholder="Type name here...">
            @error('new_product_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-4 d-none" id="newProductCategoryWrapper">
            <div class="row g-1">
                <div class="col-6">
                    <label class="form-label small mb-1 fw-semibold">Main Category</label>
                    <select id="mainCategorySelect" class="form-select" onchange="updateSubcategories()">
                        <option value="">None</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->category_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label small mb-1 fw-semibold">Subcategory</label>
                    <select id="subCategorySelect" class="form-select" disabled>
                        <option value="">Select main first</option>
                    </select>
                </div>
            </div>
            <input type="hidden" name="new_product_category_id" id="finalCategoryId">
        </div>
        
        <div class="col-md-2">
            <label class="form-label small mb-1 fw-semibold">Quantity</label>
            <input type="number" name="quantity" min="1" value="{{ old('quantity') }}"
                   class="form-control @error('quantity') is-invalid @enderror" required>
            <div id="stockIndicator" class="form-text mt-1 text-primary fw-bold" style="display: none;"></div>
            @error('quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        
        <div class="col-md-3">
            <label class="form-label small mb-1 fw-semibold">Date</label>
            <input type="date" name="received_date" value="{{ old('received_date', now()->toDateString()) }}"
                   max="{{ now()->toDateString() }}"
                   class="form-control @error('received_date') is-invalid @enderror" required>
            @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-3">
            <label class="form-label small mb-1 fw-semibold">Reason</label>
            <select name="reason" id="reasonSelect" class="form-select" onchange="toggleCustomReason()">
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
            <label class="form-label small mb-1 fw-semibold">Please specify</label>
            <input type="text" name="custom_reason" id="customReasonInput" value="{{ old('custom_reason') }}" class="form-control" placeholder="Type custom reason here...">
        </div>

        <div class="col-md-4" id="stockActionWrapper">
            <label class="form-label small mb-1 fw-semibold">Stock Action</label>
            <select name="stock_action" id="stockActionSelect" class="form-select @error('stock_action') is-invalid @enderror" required>
                <option value="deduct" class="action-existing" {{ old('stock_action') == 'deduct' ? 'selected' : '' }}>Deduct from stock</option>
                <option value="log_only" class="action-new" {{ old('stock_action') == 'log_only' ? 'selected' : '' }}>Log as defect only</option>
            </select>
            @error('stock_action') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-md-4">
            <label class="form-label small mb-1 fw-semibold">Notes (Optional)</label>
            <input name="notes" maxlength="200" value="{{ old('notes') }}" class="form-control" placeholder="e.g. found in storage room">
        </div>

        <div class="col-12 mt-3">
            <button class="btn btn-success px-4">Save Record</button>
        </div>
    </form>
</div></div>

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Product</th>
                    <th class="text-center">Qty</th>
                    <th>Reason</th>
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
                        <td>
                            @if($item->status === 'deducted')
                                <span class="badge bg-danger">Removed from Stock</span>
                            @elseif($item->status === 'pending')
                                <span class="badge bg-warning text-dark">Pending Approval</span>
                            @else
                                <span class="badge bg-secondary">Logged Only</span>
                            @endif
                        </td>
                        <td>{{ $item->user?->name ?? '-' }}</td>
                        <td class="text-end">
                            @role('admin')
                            <form action="{{ route('damaged.destroy', $item->id) }}" method="POST" class="d-inline" data-confirm="Delete this record? This cannot be undone." data-confirm-ok="Delete">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Record">Delete</button>
                            </form>
                            @endrole
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No damaged items recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">
    {{ $items->links() }}
</div>

<script>
    const categoriesData = @json($categories);

    function toggleProductMode() {
        const isNew = document.getElementById('isNewProduct').checked;
        
        // UI Elements
        const existingWrapper = document.getElementById('existingProductWrapper');
        const newWrapper = document.getElementById('newProductWrapper');
        const newCategoryWrapper = document.getElementById('newProductCategoryWrapper');
        const productSelect = document.getElementById('productSelect');
        const newProductInput = document.getElementById('newProductInput');
        const stockActionSelect = document.getElementById('stockActionSelect');
        const reasonSelect = document.getElementById('reasonSelect');

        // 1. Show/Hide Product Inputs
        if (isNew) {
            existingWrapper.classList.add('d-none');
            productSelect.required = false;
            
            newWrapper.classList.remove('d-none');
            newCategoryWrapper.classList.remove('d-none');
            newProductInput.required = true;
            
            document.getElementById('stockIndicator').style.display = 'none';
        } else {
            existingWrapper.classList.remove('d-none');
            productSelect.required = true;
            
            newWrapper.classList.add('d-none');
            newCategoryWrapper.classList.add('d-none');
            newProductInput.required = false;
            newProductInput.value = '';
            
            updateStockIndicator();
        }

        // 2. Filter Stock Action Options
        Array.from(stockActionSelect.options).forEach(opt => {
            if (isNew) {
                opt.hidden = (opt.value === 'deduct'); // Hide deduct
            } else {
                opt.hidden = (opt.value === 'log_only'); // Hide log_only
            }
        });
        // Auto-select the visible one
        stockActionSelect.value = isNew ? 'log_only' : 'deduct';

        // 3. Filter Reason Options
        Array.from(reasonSelect.options).forEach(opt => {
            if (isNew) {
                // New items can only be Defective on Arrival or Return to Supplier
                if (opt.classList.contains('reason-existing')) opt.hidden = true;
                else opt.hidden = false;
            } else {
                // Existing items can only be Torn, Stained, etc. (Not Defective on Arrival)
                if (opt.classList.contains('reason-new')) opt.hidden = true;
                else opt.hidden = false;
            }
        });

        // Reset reason if the current selection got hidden
        if (reasonSelect.options[reasonSelect.selectedIndex].hidden) {
            reasonSelect.value = isNew ? 'Defective on Arrival' : 'Torn';
        }

        toggleCustomReason();
    }

    // --- CASCADING CATEGORY LOGIC ---
    function updateSubcategories() {
        const mainSelect = document.getElementById('mainCategorySelect');
        const subSelect = document.getElementById('subCategorySelect');
        const finalInput = document.getElementById('finalCategoryId');
        const mainId = mainSelect.value;

        subSelect.innerHTML = '';
        
        if (!mainId) {
            subSelect.disabled = true;
            subSelect.innerHTML = '<option value="">Select main first</option>';
            finalInput.value = '';
            return;
        }

        const mainCategory = categoriesData.find(c => c.id == mainId);
        
        if (mainCategory && mainCategory.children && mainCategory.children.length > 0) {
            subSelect.disabled = false;
            
            const defaultOpt = document.createElement('option');
            defaultOpt.value = mainId;
            defaultOpt.textContent = `General ${mainCategory.category_name}`;
            subSelect.appendChild(defaultOpt);

            mainCategory.children.forEach(child => {
                const opt = document.createElement('option');
                opt.value = child.id;
                opt.textContent = child.category_name;
                subSelect.appendChild(opt);
            });

            finalInput.value = subSelect.value;
        } else {
            subSelect.disabled = true;
            subSelect.innerHTML = '<option value="">No subcategories</option>';
            finalInput.value = mainId;
        }
    }

    document.getElementById('subCategorySelect').addEventListener('change', function() {
        document.getElementById('finalCategoryId').value = this.value;
    });

    // --- CUSTOM REASON LOGIC ---
    function toggleCustomReason() {
        const reason = document.getElementById('reasonSelect').value;
        const wrapper = document.getElementById('customReasonWrapper');
        const input = document.getElementById('customReasonInput');

        if (reason === 'Other') {
            wrapper.classList.remove('d-none');
            input.required = true;
        } else {
            wrapper.classList.add('d-none');
            input.required = false;
            input.value = '';
        }
    }
    document.addEventListener('DOMContentLoaded', toggleCustomReason);

    // --- LIVE STOCK INDICATOR ---
    const productSelect = document.getElementById('productSelect');
    const stockIndicator = document.getElementById('stockIndicator');

    function updateStockIndicator() {
        if (document.getElementById('isNewProduct').checked) return;
        
        const selectedOption = productSelect.options[productSelect.selectedIndex];
        if (selectedOption.value) {
            const stock = selectedOption.dataset.stock;
            stockIndicator.textContent = `Current Stock: ${stock} pcs`;
            stockIndicator.style.display = 'block';
        } else {
            stockIndicator.style.display = 'none';
        }
    }

    productSelect.addEventListener('change', updateStockIndicator);

    // --- SCANNER LOGIC ---
    function scanProduct() {
        InvenScan.open('Scan Product', code => {
            const options = Array.from(productSelect.options);
            const match = options.find(opt => opt.text.includes(code) || opt.value === code);
            
            if (match) {
                productSelect.value = match.value;
                updateStockIndicator();
            } else {
                appAlert('Product not found in the dropdown. You can use the "This is a brand new item" switch above.', 'Not Found');
            }
        });
    }

    // Run once on page load to set the correct state
    document.addEventListener('DOMContentLoaded', toggleProductMode);
</script>
@endsection