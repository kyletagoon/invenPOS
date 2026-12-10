@extends('layouts.bootstrap')
@section('title', 'Low Stock')

@section('content')
<h2 class="mb-3">Low Stock</h2>
<p class="text-muted">{{ auth()->user()->hasRole('admin') ? 'Add stock or review product details for items running low.' : 'Request restocking for an item. Stock changes only after an admin approves your request.' }}</p>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-9">
        <input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Search name, SKU, barcode">
    </div>
    <div class="col-md-3"><button class="btn btn-primary w-100">Search</button></div>
</form>

<div class="table-responsive" role="region" aria-label="Low stock products" tabindex="0">
<table class="table table-striped align-middle">
    <thead>
        <tr><th>Product</th><th>SKU</th><th>Category</th><th>Stock</th><th>Reorder level</th><th>Status</th><th class="text-end">Actions</th></tr>
    </thead>
    <tbody>
        @forelse ($products as $p)
            <tr>
                <td>{{ $p->p_name }}</td>
                <td>{{ $p->sku }}</td>
                <td>{{ $p->category?->category_name }}</td>
                <td>{{ $p->p_quantity }}</td>
                <td>{{ $p->reorder_level }}</td>
                <td>
                    @if ($p->p_quantity == 0)
                        <span class="badge bg-danger">Out of stock</span>
                    @else
                        <span class="badge bg-warning text-dark">Low stock</span>
                    @endif
                </td>
                <td class="text-end">
                    @if(in_array($p->id, $pendingProductIds))
                        <span class="badge bg-warning text-dark">Awaiting approval</span>
                        @role('admin')
                            <a href="{{ route('stock-requests.index', ['status' => 'pending', 'kind' => 'product']) }}" class="btn btn-sm btn-outline-secondary">Review approvals</a>
                        @endrole
                    @else
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <a href="{{ route('products.index', ['q' => $p->sku, 'restock' => $p->id]) }}" class="btn btn-sm btn-success">{{ auth()->user()->hasRole('admin') ? 'Add stock' : 'Request restock' }}</a>
                            @role('admin')
                                <a href="{{ route('products.edit', $p) }}" class="btn btn-sm btn-outline-secondary">Edit product</a>
                            @endrole
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-muted">Nothing is low on stock.</td></tr>
        @endforelse
    </tbody>
</table>
</div>

{{ $products->links() }}
@endsection