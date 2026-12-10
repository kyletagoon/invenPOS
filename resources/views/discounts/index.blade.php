@extends('layouts.bootstrap')
@section('title', 'Discount shortcuts')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h2 class="mb-0">Discount shortcuts</h2>
        <div class="text-muted">The quick buttons cashiers see in the POS discount window. Newest first.</div>
    </div>
    <a href="{{ route('pos.index') }}" class="btn btn-outline-dark">Back to POS</a>
</div>

@include('partials.archive-tabs', ['archiveRoute' => 'discounts.index'])

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif

@unless ($archived)
<div class="card mb-4"><div class="card-body">
    <h5>Add a shortcut</h5>
    <form data-unsaved="discount shortcut" method="POST" action="{{ route('discounts.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-5">
            <label for="field-discounts-index-name-1" class="form-label small mb-1">Name</label>
            <input id="field-discounts-index-name-1" type="text" name="name" value="{{ old('name') }}" maxlength="60" class="form-control @error('name') is-invalid @enderror"
                   placeholder="Example: 3 for 100, Jeans sale, Senior" required>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-6 col-md-3">
            <label for="field-discounts-index-type-2" class="form-label small mb-1">Type</label>
            <select id="field-discounts-index-type-2" name="type" class="form-select">
                <option value="fixed" @selected(old('type') === 'fixed')>Fixed (₱ off)</option>
                <option value="percent" @selected(old('type') === 'percent')>Percentage (% off)</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="field-discounts-index-value-3" class="form-label small mb-1">Value</label>
            <input id="field-discounts-index-value-3" type="number" name="value" step="0.01" min="0.01" value="{{ old('value') }}" class="form-control @error('value') is-invalid @enderror" required>
            @error('value')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2"><button class="btn btn-dark w-100">Add</button></div>
    </form>
</div></div>

@endunless

<div class="card"><div class="card-body">
    <h5>{{ $archived ? 'Archived shortcuts' : 'Current shortcuts' }}</h5>
    <div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Name</th><th>Discount</th><th>Shown in POS</th><th></th></tr></thead>
        <tbody>
        @forelse ($presets as $p)
            <tr>
                <td class="fw-semibold">{{ $p->name }}</td>
                <td>
                    <div class="fw-bold">{{ $p->valueLabel() }} off</div>
                    <div class="small text-muted">{{ $p->type === 'percent' ? 'Percentage' : 'Fixed amount' }}</div>
                </td>
                <td>
                    @if ($archived)<span class="badge bg-secondary">Archived</span>@elseif ($p->is_active)<span class="badge bg-success">Shown</span>@else<span class="badge bg-secondary">Hidden</span>@endif
                </td>
                <td class="text-end">
                    @if ($archived)
                    <form method="POST" action="{{ route('discounts.restore', $p) }}" class="d-inline" data-confirm="Restore this record as inactive?" data-confirm-ok="Restore">
                        @csrf @method('PATCH')
                        <button class="btn btn-sm btn-outline-success">Restore</button>
                    </form>
                    @else
                    <form method="POST" action="{{ route('discounts.toggle', $p) }}" class="d-inline" data-review="static" data-review-title="{{ $p->is_active ? 'Hide discount?' : 'Show discount?' }}" data-review-message="{{ $p->is_active ? 'Hide' : 'Show' }} {{ $p->name }} in the POS discount shortcuts? Previous sales are unchanged." data-review-ok="{{ $p->is_active ? 'Hide' : 'Show' }}" data-review-class="{{ $p->is_active ? 'btn-danger' : 'btn-success' }}">
                        @csrf @method('PATCH')
                        <button class="btn btn-sm btn-outline-secondary">{{ $p->is_active ? 'Hide' : 'Show' }}</button>
                    </form>
                    <form method="POST" action="{{ route('discounts.archive', $p) }}" class="d-inline" data-confirm="Archive this record? Its history is preserved." data-confirm-ok="Archive">
                        @csrf @method('PATCH')
                        <button class="btn btn-sm btn-outline-danger">Archive</button>
                    </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-muted">{{ $archived ? 'No archived shortcuts.' : 'No shortcuts yet. Add the discounts your store gives.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <div class="mt-3">{{ $presets->links() }}</div>
</div></div>
@endsection
