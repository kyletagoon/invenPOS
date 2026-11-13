@extends('layouts.bootstrap')
@section('title', $product->exists ? 'Edit Product' : 'Add Product')

@section('content')
<div class="mx-auto" style="max-width:640px">
    <h2>{{ $product->exists ? 'Edit Product' : 'Add Product' }}</h2>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" enctype="multipart/form-data"
          action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
        @csrf
        @if ($product->exists)
            @method('PUT')
        @endif

        <div class="mb-3">
            <label class="form-label">Name of Product</label>
            <input type="text" name="p_name" class="form-control" value="{{ old('p_name', $product->p_name) }}" required>
        </div>

        @if ($product->exists)
            <div class="mb-3">
                <label class="form-label">SKU</label>
                <input type="text" class="form-control bg-light" value="{{ $product->sku }}" readonly disabled>
                <div class="form-text">This is generated automatically and cannot be changed.</div>
            </div>
        @endif

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Main Category</label>
                <select id="mainCategory" class="form-select">
                    <option value="">None</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->category_name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6 mb-3">
                <label class="form-label">Subcategory</label>
                <select id="subCategory" class="form-select" disabled>
                    <option value="">Select main category first</option>
                </select>
            </div>
        </div>
        
        <input type="hidden" name="category_id" id="finalCategoryId" value="{{ old('category_id', $product->category_id) }}">
        <div class="form-text mt-0 mb-4" style="margin-top: -10px !important;">Select a main category, then pick a subcategory if applicable.</div>

        <div class="row">
            @role('admin')
                <div class="col-md-6 mb-3">
                    <label class="form-label">Cost price</label>
                    <input type="number" step="0.01" min="0" name="cost_price" class="form-control" placeholder="0.00"
                           value="{{ old('cost_price', $product->exists ? $product->cost_price : '') }}" required>
                    <div class="form-text">What the store paid for it.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Selling price</label>
                    <input type="number" step="0.01" min="0" name="selling_price" class="form-control" placeholder="0.00"
                           value="{{ old('selling_price', $product->exists ? $product->selling_price : '') }}" required>
                    <div class="form-text">What the customer pays.</div>
                </div>
            @else
                <div class="col-md-6 mb-3">
                    <label class="form-label">Selling price</label>
                    @if ($product->exists)
                        <input type="text" class="form-control" value="{{ number_format($product->selling_price, 2) }}" readonly disabled>
                        <div class="form-text">Only an admin can change the price of an existing product.</div>
                    @else
                        <input type="number" step="0.01" min="0" name="selling_price" class="form-control" placeholder="0.00"
                               value="{{ old('selling_price') }}" required>
                        <div class="form-text">What the customer pays. An admin can correct it later.</div>
                    @endif
                </div>
            @endrole
        </div>

        <!-- HIDE QUANTITY & REORDER IF EDITING -->
        @if (!$product->exists)
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Starting Quantity (pieces)</label>
                    <input type="number" min="0" name="p_quantity" class="form-control" placeholder="How many pieces in stock"
                           value="{{ old('p_quantity') }}" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Reorder level</label>
                    <input type="number" min="0" name="reorder_level" class="form-control" placeholder="5"
                           value="{{ old('reorder_level', 5) }}" required>
                    <div class="form-text">Low-stock alert starts at this many pieces.</div>
                </div>
            </div>
        @else
            <div class="alert alert-warning py-2 mb-3">
                <i class="bi bi-info-circle"></i> To add stock, use the <a href="{{ route('products.index', ['restock' => $product->id]) }}">Add stock</a> action. To remove stock, use the <strong>Damaged Items</strong> page.
            </div>
        @endif

        <div class="mb-3">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="3">{{ old('description', $product->description) }}</textarea>
        </div>

        <div class="mb-3">
            <label class="form-label">Photo</label>
            <input type="file" name="image" accept="image/*" class="form-control">
            @if ($product->image_url)
                <img src="{{ $product->image_url }}" class="mt-2 rounded" style="height:80px" alt="">
            @endif
        </div>

        <div class="form-check mb-3">
            <input type="checkbox" name="is_active" value="1" id="is_active" class="form-check-input" @checked(old('is_active', $product->exists ? $product->is_active : true))>
            <label class="form-check-label" for="is_active">Active</label>
            <div class="form-text">Untick when this item is finished. Inactive products leave the POS and the low-stock alerts.</div>
        </div>

        <button type="submit" class="btn btn-success">Save</button>
        <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancel</a>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const categoriesData = @json($categories);
        const currentCategoryId = document.getElementById('finalCategoryId').value;

        const mainSelect = document.getElementById('mainCategory');
        const subSelect = document.getElementById('subCategory');
        const finalInput = document.getElementById('finalCategoryId');

        function populateSubcategories(mainId, selectedSubId = null) {
            subSelect.innerHTML = '';
            
            if (!mainId) {
                subSelect.disabled = true;
                subSelect.innerHTML = '<option value="">Select main category first</option>';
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
                    if (selectedSubId && selectedSubId == child.id) {
                        opt.selected = true;
                    }
                    subSelect.appendChild(opt);
                });

                finalInput.value = subSelect.value;
            } else {
                subSelect.disabled = true;
                subSelect.innerHTML = '<option value="">No subcategories</option>';
                finalInput.value = mainId;
            }
        }

        mainSelect.addEventListener('change', function() {
            populateSubcategories(this.value);
        });

        subSelect.addEventListener('change', function() {
            finalInput.value = this.value;
        });

        if (currentCategoryId) {
            let isSub = false;
            let parentId = null;

            for (const cat of categoriesData) {
                if (cat.children && cat.children.length > 0) {
                    const match = cat.children.find(child => child.id == currentCategoryId);
                    if (match) {
                        isSub = true;
                        parentId = cat.id;
                        break;
                    }
                }
            }

            if (isSub) {
                mainSelect.value = parentId;
                populateSubcategories(parentId, currentCategoryId);
            } else {
                mainSelect.value = currentCategoryId;
                populateSubcategories(currentCategoryId);
            }
        } else {
            populateSubcategories('');
        }
    });
</script>
@endsection