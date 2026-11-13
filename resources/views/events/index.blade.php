@extends('layouts.bootstrap')
@section('title', 'Events')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">Events</h2>
    <div class="text-muted">Price events for all items, whole categories or selected items. Cashiers see event prices in POS automatically.</div>
</div>

@if (session('status'))
    <div class="alert alert-success">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="card mb-4"><div class="card-body">
    <h5>New event</h5>
    <form method="POST" action="{{ route('events.store') }}">
        @csrf
        <div class="row g-2 mb-3">
            <div class="col-md-5">
                <label class="form-label small mb-1">Event name</label>
                <input type="text" name="name" value="{{ old('name') }}" maxlength="60" class="form-control" placeholder="Example: Anniversary sale" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">What happens</label>
                <select name="price_type" id="priceType" class="form-select">
                    <option value="fixed_price" @selected(old('price_type') === 'fixed_price')>Set the price of each item</option>
                    <option value="percent_off" @selected(old('price_type') === 'percent_off')>Percent off</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1" id="valueLabel">Price of each item</label>
                <div class="input-group">
                    <span class="input-group-text" id="valuePre">₱</span>
                    <input type="number" name="value" step="0.01" min="0.01" value="{{ old('value') }}" class="form-control" required>
                    <span class="input-group-text d-none" id="valueSuf">%</span>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label small mb-1 d-block">Which items</label>
            <div class="btn-group flex-wrap" role="group">
                <input type="radio" class="btn-check" name="scope" id="scAll" value="all" @checked(old('scope', 'all') === 'all')>
                <label class="btn btn-outline-dark" for="scAll">All items</label>
                <input type="radio" class="btn-check" name="scope" id="scCat" value="category_tree" @checked(in_array(old('scope'), ['category_tree', 'categories']))>
                <label class="btn btn-outline-dark" for="scCat">Categories and subcategories</label>
                <input type="radio" class="btn-check" name="scope" id="scSel" value="items" @checked(in_array(old('scope'), ['items', 'selected']))>
                <label class="btn btn-outline-dark" for="scSel">Specific items</label>
            </div>
        </div>

        <div id="eventFilters" class="mb-3 d-none">
            <div class="row g-2">
                <div class="col-md-6">
                    <label for="eventCategory" class="form-label small mb-1">1. Choose a category</label>
                    <select id="eventCategory" name="filter_category" class="form-select">
                        <option value="">Choose a category</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="eventSubcategory" class="form-label small mb-1">2. Choose a subcategory (optional)</label>
                    <select id="eventSubcategory" name="filter_subcategory" class="form-select" disabled>
                        <option value="">All subcategories and direct items</option>
                    </select>
                </div>
            </div>
            <div id="eventScopeHelp" class="small text-muted mt-2"></div>
        </div>

        <div id="catBox" class="mb-3 d-none">
            <button type="button" id="addEventCategory" class="btn btn-outline-dark btn-sm mb-2" disabled>Add category or subcategory</button>
            <div id="eventCategorySelections" class="d-flex flex-wrap gap-2"></div>
            <div id="eventCategoryEmpty" class="small text-muted">No categories added yet.</div>
        </div>

        <div id="prodBox" class="mb-3 d-none">
            <label for="prodSearch" class="form-label small mb-1">3. Select items for this event</label>
            <input type="text" id="prodSearch" class="form-control mb-2" placeholder="Search this category by name or SKU" autocomplete="off" disabled>
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <span id="eventVisibleCount" class="small text-muted" role="status"></span>
                <button type="button" id="selectVisibleProducts" class="btn btn-outline-dark btn-sm" disabled>Select all shown</button>
            </div>
            <div class="border rounded bg-white p-2" style="max-height:240px;overflow-y:auto">
                @foreach ($products as $p)
                    <label class="d-flex gap-2 align-items-center prod-row py-1 d-none" style="cursor:pointer" data-name="{{ $p->p_name . ' ' . $p->sku }}" data-category="{{ $p->category_id }}">
                        <input type="checkbox" class="form-check-input mt-0" name="products[]" value="{{ $p->id }}" @checked(in_array($p->id, old('products', [])))>
                        <span class="small">{{ $p->p_name }} <span class="text-muted">{{ $p->sku }}</span></span>
                    </label>
                @endforeach
                <div id="eventProductsEmpty" class="small text-muted">Choose a category to see its items.</div>
            </div>
            <div class="small fw-semibold mt-2" id="eventSelectedCount" role="status">0 items selected</div>
            <div id="eventSelectedProducts" class="d-flex flex-wrap gap-2 mt-1" style="max-height:160px;overflow-y:auto"></div>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">Starts (optional)</label>
                <input type="date" name="starts_on" value="{{ old('starts_on') }}" class="form-control">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1">Ends (optional)</label>
                <input type="date" name="ends_on" value="{{ old('ends_on') }}" class="form-control">
            </div>
            <div class="col-md-3"><button class="btn btn-dark w-100">Save event</button></div>
        </div>
        <div class="text-muted small mt-2">Leave the dates empty to run the event until you turn it off. The event price is never higher than the normal price.</div>
    </form>
</div></div>

<div class="card"><div class="card-body">
    <h5>Your events</h5>
    <div class="table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Event</th><th>What happens</th><th>Applies to</th><th>When</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($events as $ev)
            @php
                $status = $ev->status();
                $badge = ['Running' => 'success', 'Scheduled' => 'info', 'Ended' => 'secondary', 'Off' => 'secondary'][$status];
            @endphp
            <tr>
                <td class="fw-semibold">{{ $ev->name }}</td>
                <td>{{ $ev->whatLabel() }}</td>
                <td class="small">
                    @if ($ev->scope === 'all')
                        All items
                    @else
                        @if ($ev->categories->isNotEmpty())<div>Categories: {{ $ev->categories->map(fn ($category) => $categoryTree->label($category->id))->implode(', ') }}{{ $ev->scope === 'category_tree' ? ' (including subcategories)' : '' }}</div>@endif
                        @if (in_array($ev->scope, ['selected', 'items']) && $ev->products->isNotEmpty())<div>{{ $ev->products->count() }} selected {{ $ev->products->count() == 1 ? 'item' : 'items' }}</div><details><summary>View selected items</summary>@foreach ($ev->products as $item)<div>{{ $item->p_name }} <span class="text-muted">{{ $item->sku }}</span></div>@endforeach</details>@endif
                    @endif
                </td>
                <td class="small">
                    @if ($ev->starts_on || $ev->ends_on)
                        {{ $ev->starts_on ? \Carbon\Carbon::parse($ev->starts_on)->format('M d') : 'Now' }}
                        to {{ $ev->ends_on ? \Carbon\Carbon::parse($ev->ends_on)->format('M d, Y') : 'turned off' }}
                    @else
                        Until turned off
                    @endif
                </td>
                <td><span class="badge bg-{{ $badge }}">{{ $status }}</span></td>
                <td class="text-end">
                    <form method="POST" action="{{ route('events.toggle', $ev) }}" class="d-inline">
                        @csrf @method('PATCH')
                        <button class="btn btn-sm btn-outline-secondary">{{ $ev->is_active ? 'Turn off' : 'Turn on' }}</button>
                    </form>
                    <form method="POST" action="{{ route('events.destroy', $ev) }}" class="d-inline" data-confirm="Delete this event?" data-confirm-ok="Delete">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted">No events yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div></div>

@php
    $selectionData = [
        'categories' => $categories->map(fn ($category) => ['id' => $category->id, 'parent_id' => $category->parent_id, 'name' => $category->category_name])->values(),
        'selectedCategories' => old('categories', []),
        'filterCategory' => old('filter_category', ''),
        'filterSubcategory' => old('filter_subcategory', ''),
    ];
@endphp
<script type="application/json" id="eventSelectionData">@json($selectionData)</script>
@vite('resources/js/event-selection.js')
<script>
    (function () {
        const $ = id => document.getElementById(id);

        function syncType() {
            const pct = $('priceType').value === 'percent_off';
            $('valueLabel').textContent = pct ? 'Percent off' : 'Price of each item';
            $('valuePre').classList.toggle('d-none', pct);
            $('valueSuf').classList.toggle('d-none', !pct);
        }
        $('priceType').addEventListener('change', syncType);
        syncType();

    })();
</script>
@endsection