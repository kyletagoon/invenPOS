@extends('layouts.bootstrap')
@section('title', 'Categories')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Categories</h2>
    <button type="button" class="btn btn-success"
            onclick="openCat('add', '{{ route('categories.store') }}', '')">Add category</button>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="card shadow-sm mb-4">
    <ul class="list-group list-group-flush">
        @forelse ($categories as $category)
            <li class="list-group-item bg-light d-flex justify-content-between align-items-center py-3">
                <div>
                    <h5 class="mb-0 fw-bold">{{ $category->category_name }}</h5>
                    <small class="text-muted">{{ $category->products_count }} {{ $category->products_count == 1 ? 'product' : 'products' }}</small>
                </div>
                <div>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-url="{{ route('categories.update', $category) }}"
                            data-name="{{ $category->category_name }}"
                            onclick="openCat('edit', this.dataset.url, this.dataset.name)">Edit</button>
                    @role('admin')
                        <button type="button" class="btn btn-sm btn-outline-danger"
                                data-url="{{ route('categories.destroy', $category) }}"
                                data-name="{{ $category->category_name }}"
                                onclick="openDelete(this.dataset.url, this.dataset.name)">Delete</button>
                    @endrole
                </div>
            </li>
            
        @empty
            <li class="list-group-item text-center text-muted py-4">No categories yet.</li>
        @endforelse
    </ul>
</div>

{{ $categories->links() }}

<!-- Add / Edit window -->
<div class="modal fade" id="catModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <form data-unsaved="category details" method="POST" id="catForm" class="modal-content" action="{{ old('_action', route('categories.store')) }}">
            @csrf
            <input type="hidden" name="_method" value="PUT" id="catMethod" disabled>
            <input type="hidden" name="_mode" id="catMode" value="{{ old('_mode', 'add') }}">
            <input type="hidden" name="_action" id="catAction" value="{{ old('_action', route('categories.store')) }}">

            <div class="modal-header">
                <h5 class="modal-title" id="catTitle">Add category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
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

@role('admin')
<!-- Delete window -->
<div class="modal fade" id="delModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <form method="POST" id="delForm" class="modal-content">
            @csrf
            @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title">Delete category?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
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
@endrole

<script>
    const catEl = document.getElementById('catModal');

    function setCatMode(mode, action) {
        document.getElementById('catForm').action = action;
        document.getElementById('catMethod').disabled = (mode !== 'edit');
        document.getElementById('catMode').value = mode;
        document.getElementById('catAction').value = action;
        document.getElementById('catTitle').textContent = mode === 'edit' ? 'Edit category' : 'Add category';
    }

    function openCat(mode, action, name) {
        setCatMode(mode, action);
        document.getElementById('catName').value = name;
        bootstrap.Modal.getOrCreateInstance(catEl).show();
    }

    function openDelete(action, name) {
        document.getElementById('delForm').action = action;
        document.getElementById('delName').textContent = name;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('delModal')).show();
    }

    catEl.addEventListener('shown.bs.modal', () => document.getElementById('catName').focus());

    document.addEventListener('DOMContentLoaded', () => {
        @if ($errors->any())
            setCatMode(@json(old('_mode', 'add')), @json(old('_action', route('categories.store'))));
            bootstrap.Modal.getOrCreateInstance(catEl).show();
        @endif
    });
</script>
@endsection