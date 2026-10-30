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
                    <a href="{{ route('products.label', $product) }}" target="_blank" class="btn btn-sm btn-outline-secondary">Label</a>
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
</script>
@endsection