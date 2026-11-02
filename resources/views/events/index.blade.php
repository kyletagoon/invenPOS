@extends('layouts.bootstrap')
@section('title', 'Events')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">Events</h2>
    <div class="text-muted">Store-wide price events, like "All items ₱99". Cashiers see the event price in POS automatically.</div>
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
            <div class="btn-group" role="group">
                <input type="radio" class="btn-check" name="scope" id="scAll" value="all" @checked(old('scope', 'all') === 'all')>
                <label class="btn btn-outline-dark" for="scAll">All items</label>
                <input type="radio" class="btn-check" name="scope" id="scCat" value="categories" @checked(old('scope') === 'categories')>
                <label class="btn btn-outline-dark" for="scCat">Selected categories only</label>
                <input type="radio" class="btn-check" name="scope" id="scSel" value="selected" @checked(old('scope') === 'selected')>
                <label class="btn btn-outline-dark" for="scSel">Selected items and categories</label>
            </div>
        </div>

        <div id="catBox" class="mb-3 d-none">
            <label class="form-label small mb-1">Categories</label>
            <div class="row g-1">
                @foreach ($categories as $c)
                    <div class="col-6 col-md-3">
                        <label class="d-flex gap-2 align-items-center border rounded px-2 py-2 bg-white" style="cursor:pointer">
                            <input type="checkbox" class="form-check-input mt-0" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, old('categories', [])))>
                            <span class="small">{{ $c->category_name }}</span>
                        </label>
                    </div>
                @endforeach
            </div>
        </div>

        <div id="prodBox" class="mb-3 d-none">
            <label class="form-label small mb-1">Items</label>
            <input type="text" id="prodSearch" class="form-control mb-2" placeholder="Search items by name or SKU" autocomplete="off">
            <div class="border rounded bg-white p-2" style="max-height:240px;overflow-y:auto">
                @foreach ($products as $p)
                    <label class="d-flex gap-2 align-items-center prod-row py-1" style="cursor:pointer" data-name="{{ strtolower($p->p_name . ' ' . $p->sku) }}">
                        <input type="checkbox" class="form-check-input mt-0" name="products[]" value="{{ $p->id }}" @checked(in_array($p->id, old('products', [])))>
                        <span class="small">{{ $p->p_name }} <span class="text-muted">{{ $p->sku }}</span></span>
                    </label>
                @endforeach
            </div>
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
                        @if ($ev->categories->isNotEmpty())<div>Categories: {{ $ev->categories->pluck('category_name')->implode(', ') }}</div>@endif
                        @if ($ev->scope === 'selected' && $ev->products->isNotEmpty())<div>{{ $ev->products->count() }} selected {{ $ev->products->count() == 1 ? 'item' : 'items' }}</div>@endif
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

<script>
    (function () {
        const $ = id => document.getElementById(id);

        function syncScope() {
            const v = document.querySelector('input[name="scope"]:checked').value;
            $('catBox').classList.toggle('d-none', v === 'all');
            $('prodBox').classList.toggle('d-none', v !== 'selected');
        }
        document.querySelectorAll('input[name="scope"]').forEach(r => r.addEventListener('change', syncScope));
        syncScope();

        function syncType() {
            const pct = $('priceType').value === 'percent_off';
            $('valueLabel').textContent = pct ? 'Percent off' : 'Price of each item';
            $('valuePre').classList.toggle('d-none', pct);
            $('valueSuf').classList.toggle('d-none', !pct);
        }
        $('priceType').addEventListener('change', syncType);
        syncType();

        $('prodSearch').addEventListener('input', e => {
            const q = e.target.value.trim().toLowerCase();
            document.querySelectorAll('.prod-row').forEach(r => r.classList.toggle('d-none', q && !r.dataset.name.includes(q)));
        });
    })();
</script>
@endsection