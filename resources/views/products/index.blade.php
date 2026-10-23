@extends('layouts.bootstrap')
@section('title', 'Products')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Products</h2>
    <a href="{{ route('products.create') }}" class="btn btn-success">Add product</a>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif

<form method="GET" action="{{ route('products.index') }}" class="row g-2 mb-3">
    <div class="col-md-5">
        <input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Search name, SKU, barcode">
    </div>
    <div class="col-md-4">
        <select name="category" class="form-select">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->category_name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <button type="submit" class="btn btn-primary w-100">Filter</button>
    </div>
</form>

<table class="table table-striped align-middle">
    <thead>
        <tr><th>Name</th><th>Category</th><th>Price</th><th>Stock</th><th></th></tr>
    </thead>
    <tbody>
        @forelse ($products as $product)
            <tr>
                <td>{{ $product->p_name }}</td>
                <td>{{ $product->category?->category_name }}</td>
                <td>{{ $product->selling_price }}</td>
                <td>{{ $product->p_quantity }} {{ $product->unit }}</td>
                <td>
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
            <tr><td colspan="5" class="text-muted">No products found.</td></tr>
        @endforelse
    </tbody>
</table>

{{ $products->links() }}
@endsection