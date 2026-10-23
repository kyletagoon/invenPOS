@extends('layouts.bootstrap')
@section('title', 'Categories')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Categories</h2>
    <a href="{{ route('categories.create') }}" class="btn btn-success">Add category</a>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<table class="table table-striped align-middle">
    <thead>
        <tr><th>Name</th><th>Products</th><th>Actions</th></tr>
    </thead>
    <tbody>
        @forelse ($categories as $category)
            <tr>
                <td>{{ $category->category_name }}</td>
                <td>{{ $category->products_count }}</td>
                <td>
                    <a href="{{ route('categories.edit', $category) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                    @role('admin')
                        <form method="POST" action="{{ route('categories.destroy', $category) }}"
                              class="d-inline" onsubmit="return confirm('Delete this category?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    @endrole
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="text-muted">No categories yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{ $categories->links() }}
@endsection