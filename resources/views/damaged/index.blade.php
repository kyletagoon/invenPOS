@extends('layouts.bootstrap')
@section('title', 'Damaged products')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">Damaged products</h2>
    <p class="text-muted mb-0">Record items that are damaged, whether they arrived damaged or were damaged after being counted in stock.</p>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

<div class="card mb-4"><div class="card-body">
    <form method="POST" action="{{ route('damaged.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-4">
            <label class="form-label small mb-1">Product</label>
            <select name="product_id" class="form-select @error('product_id') is-invalid @enderror" required>
                <option value="">Choose a product</option>
                @foreach ($products as $p)
                    <option value="{{ $p->id }}" {{ old('product_id') == $p->id ? 'selected' : '' }}>
                        {{ $p->p_name }} ({{ $p->p_quantity }} in stock)
                    </option>
                @endforeach
            </select>
            @error('product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Quantity</label>
            <input type="number" name="quantity" min="1" value="{{ old('quantity') }}"
                   class="form-control @error('quantity') is-invalid @enderror" required>
            @error('quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Date</label>
            <input type="date" name="received_date" value="{{ old('received_date', now()->toDateString()) }}"
                   max="{{ now()->toDateString() }}"
                   class="form-control @error('received_date') is-invalid @enderror" required>
            @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-1">What is damaged?</label>
            <input name="reason" maxlength="200" value="{{ old('reason') }}" class="form-control"
                   placeholder="e.g. torn, stained, missing buttons">
        </div>

        <div class="col-12 mt-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="deduct_stock" value="1" id="deductStock"
                       {{ old('deduct_stock') ? 'checked' : '' }}>
                <label class="form-check-label" for="deductStock">
                    <strong>Also remove these from current stock</strong>
                </label>
                <div class="form-text">
                    Leave unchecked if the items arrived damaged and were never added to stock.
                    Check it if the items are already counted in stock and can no longer be sold.
                    Employee requests to remove stock wait for an admin to approve.
                </div>
            </div>
        </div>

        <div class="col-12">
            <button class="btn btn-success">Save</button>
        </div>
    </form>
</div></div>

<table class="table table-striped align-middle">
    <thead><tr><th>Date</th><th>Product</th><th>Qty</th><th>Details</th><th>Recorded by</th></tr></thead>
    <tbody>
        @forelse ($items as $item)
            <tr>
                <td>{{ $item->received_date->format('M d, Y') }}</td>
                <td>{{ $item->product?->p_name ?? '-' }}</td>
                <td>{{ $item->quantity }}</td>
                <td>{{ $item->reason ?: '-' }}</td>
                <td>{{ $item->user?->name ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">No damaged items recorded.</td></tr>
        @endforelse
    </tbody>
</table>

{{ $items->links() }}
@endsection