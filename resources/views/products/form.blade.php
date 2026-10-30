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
            <label class="form-label">Name</label>
            <input type="text" name="p_name" class="form-control" value="{{ old('p_name', $product->p_name) }}" required>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">SKU (leave blank to auto-generate)</label>
                <input type="text" name="sku" class="form-control" value="{{ old('sku', $product->sku) }}">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Barcode</label>
                <input type="text" name="barcode" class="form-control" value="{{ old('barcode', $product->barcode) }}">
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Category</label>
                <select name="category_id" class="form-select">
                    <option value="">None</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->category_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Supplier</label>
                <select name="supplier_id" class="form-select">
                    <option value="">None</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(old('supplier_id', $product->supplier_id) == $supplier->id)>{{ $supplier->supplier_name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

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

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Quantity (pieces)</label>
                <input type="number" min="0" name="p_quantity" class="form-control" placeholder="How many pieces in stock"
                       value="{{ old('p_quantity', $product->exists ? $product->p_quantity : '') }}" required>
                @role('admin')
                @else
                    <div class="form-text text-warning-emphasis">Quantity changes need an admin's approval.</div>
                @endrole
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Reorder level</label>
                @role('admin')
                    <input type="number" min="0" name="reorder_level" class="form-control" placeholder="5"
                           value="{{ old('reorder_level', $product->reorder_level) }}" required>
                    <div class="form-text">Low-stock alert starts at this many pieces.</div>
                @else
                    <input type="number" class="form-control" value="{{ $product->reorder_level ?? 5 }}" readonly disabled>
                    <div class="form-text">Only an admin can change this.</div>
                @endrole
            </div>
        </div>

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
            <input type="checkbox" name="is_active" value="1" id="is_active" class="form-check-input" @checked(old('is_active', $product->is_active))>
            <label class="form-check-label" for="is_active">Active</label>
            <div class="form-text">Untick when this item is finished. Inactive products leave the POS and the low-stock alerts.</div>
        </div>

        <button type="submit" class="btn btn-success">Save</button>
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
@endsection