@extends('layouts.bootstrap')
@section('title', $product->exists ? 'Edit Product' : 'Add Product')

@section('content')
@php
    $isAdmin = auth()->user()->hasRole('admin');
    $needsApproval = $product->exists && \App\Models\StockRequest::productNeedsApproval($product->id);
@endphp
<div class="mx-auto view-max-width-640px">
    <h2>{{ $product->exists ? 'Edit Product' : ($isAdmin ? 'Add Product' : 'Submit New Product') }}</h2>

    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul></div>
    @endif

    @if (!$isAdmin)
        <div class="alert alert-info">An admin must confirm the selling price and starting stock before this product becomes available in POS.</div>
    @elseif ($needsApproval)
        <div class="alert alert-warning">This product requires approval. Review its price and starting stock in <a href="{{ route('stock-requests.index') }}">Stock approvals</a>.</div>
    @endif

    <form @if (!$isAdmin && !$product->exists) data-review="product" data-review-title="Submit new product for approval?" data-review-message="An administrator will review the product before it becomes available in POS." data-review-ok="Submit for approval" data-review-class="btn-success" @endif data-unsaved="product details" method="POST" enctype="multipart/form-data"
          action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="mb-3">
            <label for="p_name" class="form-label">Name of Product</label>
            <input id="p_name" type="text" name="p_name" maxlength="100" class="form-control" value="{{ old('p_name', $product->p_name) }}" required>
        </div>

        @if ($product->exists)
            <div class="mb-3">
                <label class="form-label">SKU</label>
                <input type="text" class="form-control bg-light" value="{{ $product->sku }}" readonly disabled>
                <div class="form-text">This is generated automatically and cannot be changed.</div>
            </div>
        @endif

        <div class="mb-3">
            <label for="category_id" class="form-label">Category</label>
            <select id="category_id" name="category_id" class="form-select">
                <option value="">None</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->category_name }}</option>
                @endforeach
            </select>
        </div>

        <div class="row">
            @if ($isAdmin)
                <div class="col-md-6 mb-3">
                    <label for="cost_price" class="form-label">Cost price</label>
                    <input id="cost_price" type="number" step="0.01" min="0" name="cost_price" class="form-control" placeholder="0.00" value="{{ old('cost_price', $product->exists ? $product->cost_price : '') }}" required>
                    <div class="form-text">What the store paid for it. Only admins can see this field.</div>
                </div>
            @endif
            <div class="col-md-6 mb-3">
                <label for="selling_price" class="form-label">{{ $isAdmin ? 'Selling price' : 'Suggested selling price' }}</label>
                <input id="selling_price" type="number" step="0.01" min="0" name="selling_price" class="form-control" placeholder="0.00" value="{{ old('selling_price', $product->exists ? $product->selling_price : '') }}" required>
                <div class="form-text">{{ $isAdmin ? 'What the customer pays.' : 'The admin will review and confirm the final selling price.' }}</div>
            </div>
        </div>

        @if (!$product->exists)
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="p_quantity" class="form-label">{{ $isAdmin ? 'Starting Quantity (pieces)' : 'Requested starting quantity (pieces)' }}</label>
                    <input id="p_quantity" type="number" min="0" step="1" name="p_quantity" class="form-control" placeholder="How many pieces in stock" value="{{ old('p_quantity') }}" required>
                </div>
                @if ($isAdmin)
                    <div class="col-md-6 mb-3">
                        <label for="reorder_level" class="form-label">Reorder level</label>
                        <input id="reorder_level" type="number" min="0" step="1" name="reorder_level" class="form-control" value="{{ old('reorder_level', 5) }}" required>
                        <div class="form-text">Low-stock alert starts at this many pieces.</div>
                    </div>
                @endif
            </div>
        @else
            <div class="alert alert-warning py-2 mb-3">
                To add stock, use the <a href="{{ route('products.index', ['restock' => $product->id]) }}">Add stock</a> action. To remove stock, use the <strong>Damaged Items</strong> page.
            </div>
        @endif

        <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea id="description" name="description" maxlength="1000" class="form-control" rows="3">{{ old('description', $product->description) }}</textarea>
        </div>

        @if (!$isAdmin && !$product->exists)
            <div class="mb-3">
                <label for="submission_note" class="form-label">Note to admin (optional)</label>
                <textarea id="submission_note" name="submission_note" maxlength="255" class="form-control" rows="3" placeholder="Example: New delivery received. Please confirm the suggested price.">{{ old('submission_note') }}</textarea>
                <div class="form-text">Up to 255 characters. This note will be saved with your request.</div>
            </div>
        @endif

        <div class="mb-3">
            <label for="image" class="form-label">Photo</label>
            <input id="image" type="file" name="image" accept="image/*" class="form-control">
            @if ($product->image_url)
                <img src="{{ $product->image_url }}" class="mt-2 rounded view-height-80px" alt="{{ $product->p_name }}">
            @endif
        </div>

        @if ($isAdmin && !$needsApproval)
            <div class="form-check mb-3">
                <input type="checkbox" name="is_active" value="1" id="is_active" class="form-check-input" @checked(old('is_active', $product->exists ? $product->is_active : true))>
                <label class="form-check-label" for="is_active">Active</label>
                <div class="form-text">Inactive products leave the POS and low-stock alerts.</div>
            </div>
        @endif

        <button type="submit" class="btn btn-success">{{ $isAdmin ? 'Save' : 'Submit for Approval' }}</button>
        <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancel</a>
    </form>
</div>
@endsection
