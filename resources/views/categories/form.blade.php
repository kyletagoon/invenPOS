@extends('layouts.bootstrap')
@section('title', $category->exists ? 'Edit category' : 'Add category')

@section('content')
<div class="mx-auto" style="max-width:480px">
    <h2>{{ $category->exists ? 'Edit category' : 'Add category' }}</h2>

    <form data-unsaved="category details" method="POST"
          action="{{ $category->exists ? route('categories.update', $category) : route('categories.store') }}">
        @csrf
        @if ($category->exists)
            @method('PUT')
        @endif

        <div class="mb-3">
            <label for="category_name" class="form-label">Name</label>
            <input id="category_name" type="text" name="category_name"
                   class="form-control @error('category_name') is-invalid @enderror"
                   value="{{ old('category_name', $category->category_name) }}" required>
            @error('category_name')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-success">Save</button>
        <a href="{{ route('categories.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
</div>
@endsection