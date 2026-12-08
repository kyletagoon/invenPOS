@extends('layouts.bootstrap')
@section('title', 'Categories')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/categories.css') }}">
<div class="sc-category-heading">
    <div>
        <div class="sc-eyebrow">Inventory</div>
        <h2>Categories</h2>
        <p>Find products by category. Counts show product entries.</p>
    </div>
    <div class="sc-category-heading-actions">
        <span class="sc-category-total">{{ number_format($categories->total()) }} {{ $categories->total() == 1 ? 'category' : 'categories' }}</span>
        @role('admin')
    <button type="button" class="btn btn-dark"
            data-action="category-add" data-url="{{ route('categories.store') }}">Add category</button>
    @endrole
    </div>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="sc-category-grid">
        @forelse ($categories as $category)
            <article class="sc-category-card">
                <a href="{{ route('products.index', ['category_id' => $category->id]) }}"
                   class="sc-category-link">
                    <div class="sc-category-top">
                        <span class="sc-category-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                        </span>
                        <span class="sc-category-count">{{ number_format($category->products_count) }} {{ $category->products_count == 1 ? 'product' : 'products' }}</span>
                    </div>
                    <h3 class="sc-category-name">{{ $category->category_name }}</h3>
                    <span class="sc-category-browse">View products <span class="sc-category-arrow" aria-hidden="true">&rarr;</span></span>
                </a>
                @role('admin')
                <div class="sc-category-actions">
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-url="{{ route('categories.update', $category) }}"
                            data-name="{{ $category->category_name }}"
                            data-action="category-edit">Edit</button>
                        <button type="button" class="btn btn-sm btn-outline-danger"
                                data-url="{{ route('categories.destroy', $category) }}"
                                data-name="{{ $category->category_name }}"
                                data-action="category-delete">Delete</button>
                </div>
                @endrole
            </article>
            
        @empty
            <div class="sc-category-empty">
                <h3>No categories yet.</h3>
                <p>{{ auth()->user()->hasRole('admin') ? 'Add a category to organize your products.' : 'Categories will appear here when an admin adds them.' }}</p>
            </div>
        @endforelse
</div>

{{ $categories->links() }}

@role('admin')
<!-- Add / Edit window -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered view-max-width-420px" >
        <form data-unsaved="category details" method="POST" id="catForm" class="modal-content" action="{{ old('_action', route('categories.store')) }}">
            @csrf
            <input type="hidden" name="_method" value="PUT" id="catMethod" disabled>
            <input type="hidden" name="_mode" id="catMode" value="{{ old('_mode', 'add') }}">
            <input type="hidden" name="_action" id="catAction" value="{{ old('_action', route('categories.store')) }}">

            <div class="modal-header">
                <h5 class="modal-title" id="catTitle">Add category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                
                <div class="mb-3">
                    <label class="form-label">Name</label>
                    <input type="text" name="category_name" id="catName" maxlength="100" required
                           class="form-control @error('category_name') is-invalid @enderror"
                           value="{{ old('category_name') }}">
                    @error('category_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>


            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete window -->
<div class="modal fade" id="delModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered view-max-width-420px" >
        <form method="POST" id="delForm" class="modal-content">
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title">Delete category?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0">Are you sure you want to delete <strong id="delName"></strong>? This cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete</button>
            </div>
        </form>
    </div>
</div>

@php
$frontend_categories = [
    'mode' => old('_mode', 'add'),
    'actionUrl' => old('_action', route('categories.store')),
    'hasErrors' => (bool) ($errors->any())
];
@endphp
<script type="application/json">@json($frontend_categories)</script>
<script src="{{ asset('js/frontend/categories.js') }}"></script>
@endrole
@endsection
