@extends('layouts.bootstrap')
@section('title', $isAdmin ? 'Stock approvals' : 'My stock requests')

@section('content')
<style>
    .approval-table { min-width: 760px; }
    .approval-table th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); white-space: nowrap; }
    .approval-table td, .approval-table th { padding: 1rem; }
    .approval-date { white-space: nowrap; min-width: 110px; }
    .approval-product { min-width: 180px; max-width: 300px; overflow-wrap: anywhere; }
    .approval-person { min-width: 140px; max-width: 200px; overflow-wrap: anywhere; }
    .approval-note { max-width: 260px; overflow-wrap: anywhere; }
    .approval-review-note { white-space: pre-line; overflow-wrap: anywhere; }
    .approval-actions { white-space: nowrap; }
    .approval-summary { background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); border-radius: 12px; padding: 1rem; }
    .approval-photo { width: 88px; height: 88px; flex: 0 0 88px; border-radius: 10px; border: 1px solid var(--bs-border-color); background: var(--bs-body-bg); overflow: hidden; }
    .approval-photo img { width: 100%; height: 100%; object-fit: cover; }
    .approval-photo span { width: 100%; height: 100%; display: grid; place-items: center; color: var(--bs-secondary-color); font-size: .75rem; }
    .approval-photo [hidden] { display: none !important; }
    .approval-product-info { min-width: 0; overflow-wrap: anywhere; }
    .approval-detail { overflow-wrap: anywhere; white-space: pre-line; }
    .approval-modal .modal-header { padding: 1.25rem 1.5rem; }
    .approval-modal .modal-body { padding: 1.5rem; }
    .approval-modal .modal-footer { padding: 1rem 1.5rem; gap: .5rem; }
    .approval-modal .form-label { font-weight: 600; }
    @media (max-width: 575.98px) {
        .approval-modal .modal-header, .approval-modal .modal-body, .approval-modal .modal-footer { padding: 1rem; }
        .approval-modal .modal-footer .btn { flex: 1 1 auto; }
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="mb-1">{{ $isAdmin ? 'Stock approvals' : 'My stock requests' }}</h2>
        <p class="text-muted mb-0">{{ $isAdmin ? 'Review product details and prices before approving. Stock requests remain separate.' : 'Track your submitted products and stock requests.' }}</p>
    </div>
    <span class="badge rounded-pill bg-secondary">{{ $requests->total() }} {{ $requests->total() == 1 ? 'request' : 'requests' }}</span>
</div>

@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0">
        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul></div>
@endif

<div class="alert alert-light border small mb-3" role="note">
    <strong>{{ $isAdmin ? 'Waiting for your review:' : 'Waiting for admin:' }}</strong> {{ $statusCounts['pending'] ?? 0 }}
    <span class="ms-3">Approved: {{ $statusCounts['approved'] ?? 0 }}</span>
    <span class="ms-3">Rejected: {{ $statusCounts['rejected'] ?? 0 }}</span>
    <div class="mt-1 text-muted">Submitting a request does not change stock. Approval applies the change; rejection leaves stock unchanged.</div>
</div>
<form method="GET" action="{{ route('stock-requests.index') }}" class="card card-body mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="requestStatus" class="form-label small">Request status</label>
            <select id="requestStatus" name="status" class="form-select">
                @foreach(['all' => 'All statuses', 'pending' => 'Waiting for admin', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label for="requestKind" class="form-label small">Request type</label>
            <select id="requestKind" name="kind" class="form-select">
                @foreach(['all' => 'All request types', 'product' => 'New product', 'addition' => 'Stock addition', 'removal' => 'Stock removal'] as $value => $label)
                    <option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button class="btn btn-dark" type="submit">Apply filters</button>
            <a class="btn btn-outline-secondary" href="{{ route('stock-requests.index') }}">Clear filters</a>
        </div>
    </div>
</form>
<div class="card border-0 shadow-sm mb-3">
    <div class="table-responsive" role="region" aria-label="Product and stock requests" tabindex="0">
        <table class="table table-hover align-middle mb-0 approval-table">
            <thead><tr>
                <th>Date</th><th>Product</th><th>Requested by</th><th class="text-end">Quantity</th><th>Status</th><th>Reason / Remarks</th>
                @if ($isAdmin)<th class="text-end">Actions</th>@endif
            </tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td class="approval-date">
                            <div>{{ $r->created_at->format('M d, Y') }}</div>
                            <div class="small text-muted">{{ $r->created_at->format('h:i A') }}</div>
                        </td>
                        <td class="approval-product">
                            <div class="fw-semibold mb-1">{{ $r->product?->p_name ?? 'Product unavailable' }}</div>
                            @if ($r->is_new_product)
                                <span class="badge bg-info text-dark">New product</span>
                                @if ($r->status === 'pending')
                                    <div class="small text-muted mt-1">Suggested: ₱{{ number_format($r->product?->selling_price ?? 0, 2) }}</div>
                                @endif
                            @else
                                <span class="badge bg-secondary">{{ $r->quantity_change >= 0 ? 'Stock addition' : 'Stock removal' }}</span>
                            @endif
                        </td>
                        <td class="approval-person">{{ $r->requester?->name ?? '-' }}</td>
                        <td class="text-end fw-bold {{ $r->quantity_change >= 0 ? 'text-success' : 'text-danger' }}">
                            {{ sprintf('%+d', $r->quantity_change) }}
                            <div class="small text-muted fw-normal">{{ $r->is_new_product ? 'requested pieces' : 'pieces' }}</div>
                        </td>
                        <td>
                            @if ($r->status === 'pending')<span class="badge bg-warning text-dark">Waiting for admin</span>
                            @elseif ($r->status === 'approved')<span class="badge bg-success">Approved</span>
                            @else<span class="badge bg-danger">Rejected</span>@endif
                            <div class="small text-muted mt-1 approval-note">{{ $r->status === 'pending' ? 'No stock change yet.' : ($r->status === 'approved' ? ($r->is_new_product ? 'Product approved for POS.' : 'Stock change applied.') : 'No stock change. Read the review note.') }}</div>
                            @if ($r->reviewed_at)<div class="small text-muted">{{ $r->reviewed_at->format('M d, Y h:i A') }}</div>@endif
                            @if ($r->reviewer)<div class="small text-muted mt-1 approval-note">by {{ $r->reviewer->name }}</div>@endif
                        </td>
                        <td class="small approval-note approval-review-note">
                            @if (filled($r->reason))<div><strong>Submission:</strong> {{ $r->reason }}</div>@endif
                            @if (filled($r->review_note))<div><strong>Review:</strong> {{ $r->review_note }}</div>@endif
                            @if (blank($r->reason) && blank($r->review_note))—@endif
                        </td>
                        @if ($isAdmin)
                            <td class="text-end approval-actions">
                                @if ($r->status === 'pending')
                                    @if ($r->is_new_product)
                                        <button type="button" class="btn btn-dark btn-sm px-3" data-bs-toggle="modal" data-bs-target="#approval-{{ $r->id }}">Review product</button>
                                    @else
                                        <div class="d-flex justify-content-end gap-2">
                                            <form method="POST" action="{{ route('stock-requests.approve', $r) }}" data-review="static" data-review-title="Approve stock request?" data-review-message="Approve stock change of {{ sprintf('%+d', $r->quantity_change) }} pieces for {{ $r->product?->p_name ?? 'Product unavailable' }}? This will apply the requested stock change." data-review-ok="Approve stock" data-review-class="btn-success">
                                                @csrf @method('PATCH')
                                                <button type="submit" class="btn btn-success btn-sm">Approve stock</button>
                                            </form>
                                            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#reject-{{ $r->id }}">Reject</button>
                                        </div>
                                    @endif
                                @else
                                    <span class="text-muted small">Reviewed</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $isAdmin ? 7 : 6 }}" class="text-center text-muted py-5">No requests match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{ $requests->links() }}

@if ($isAdmin)
    @foreach ($requests as $r)
        @if ($r->status === 'pending')
            @if ($r->is_new_product)
                @php
                    $retry = (string) old('approval_request_id') === (string) $r->id;
                @endphp
                <div class="modal fade approval-modal" id="approval-{{ $r->id }}" tabindex="-1" aria-labelledby="approval-title-{{ $r->id }}" aria-hidden="true" data-reopen="{{ $retry && $errors->any() ? 'true' : 'false' }}">
                    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <div><h5 class="modal-title fw-bold" id="approval-title-{{ $r->id }}">Review new product</h5><div class="small text-muted">Confirm the price and starting stock before making it available in POS.</div></div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                @if ($retry && $errors->any())
                                    <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                                @endif
                                <div class="approval-summary mb-4">
                                    <div class="d-flex align-items-start gap-3">
                                        <div class="approval-photo">
                                            @if ($r->product?->image_url)
                                                <img src="{{ $r->product->image_url }}" alt="{{ $r->product->p_name }}" data-approval-photo>
                                                <span hidden>No image</span>
                                            @else
                                                <span>No image</span>
                                            @endif
                                        </div>
                                        <div class="flex-grow-1 approval-product-info">
                                            <h5 class="fw-bold mb-1">{{ $r->product?->p_name ?? 'Product unavailable' }}</h5>
                                            <div class="small text-muted">SKU: {{ $r->product?->sku ?? '-' }}</div>
                                            <div class="small text-muted">Requested by {{ $r->requester?->name ?? '-' }}</div>
                                        </div>
                                    </div>
                                    <div class="row g-3 mt-1">
                                        <div class="col-6"><div class="small text-muted">Suggested selling price</div><div class="fw-bold fs-5">₱{{ number_format($r->product?->selling_price ?? 0, 2) }}</div></div>
                                        <div class="col-6"><div class="small text-muted">Requested starting stock</div><div class="fw-bold fs-5">{{ $r->quantity_change }} pieces</div></div>
                                    </div>
                                    @if ($r->product?->description)
                                        <div class="small text-muted mt-3">Description</div><div class="approval-detail">{{ $r->product->description }}</div>
                                    @endif
                                    @if ($r->reason)
                                        <div class="small text-muted mt-3">Staff submission note</div><div class="small approval-detail">{{ $r->reason }}</div>
                                    @endif
                                </div>
                                <h6 class="fw-bold mb-3">Admin review</h6>
                                <form id="approve-form-{{ $r->id }}" data-unsaved="product approval details" method="POST" action="{{ route('stock-requests.approve', $r) }}">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="approval_request_id" value="{{ $r->id }}">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="price-{{ $r->id }}" class="form-label">Final selling price</label>
                                            <div class="input-group"><span class="input-group-text">₱</span><input id="price-{{ $r->id }}" name="selling_price" type="number" min="0.01" step="0.01" class="form-control" value="{{ $retry ? old('selling_price') : $r->product?->selling_price }}" required></div>
                                            <div class="form-text">The price customers will pay.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="cost-{{ $r->id }}" class="form-label">Cost price (admin only)</label>
                                            <div class="input-group"><span class="input-group-text">₱</span><input id="cost-{{ $r->id }}" name="cost_price" type="number" min="0" step="0.01" class="form-control" placeholder="0.00" value="{{ $retry ? old('cost_price') : '' }}" required></div>
                                            <div class="form-text">What the store paid per piece.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="quantity-{{ $r->id }}" class="form-label">Approved starting stock</label>
                                            <input id="quantity-{{ $r->id }}" name="quantity" type="number" min="0" max="2147483647" step="1" class="form-control" value="{{ $retry ? old('quantity') : $r->quantity_change }}" required>
                                            <div class="form-text">Confirm the pieces actually received.</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="reorder-{{ $r->id }}" class="form-label">Reorder level</label>
                                            <input id="reorder-{{ $r->id }}" name="reorder_level" type="number" min="0" max="2147483647" step="1" class="form-control" value="{{ $retry ? old('reorder_level') : $r->product?->reorder_level }}" required>
                                            <div class="form-text">Low-stock alert starts at this quantity.</div>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <label for="approval-note-{{ $r->id }}" class="form-label">Approval note (optional)</label>
                                        <textarea id="approval-note-{{ $r->id }}" name="approval_note" maxlength="160" class="form-control" rows="3" placeholder="Example: Price checked and pieces counted.">{{ $retry ? old('approval_note') : '' }}</textarea>
                                        <div class="form-text">Up to 160 characters. Visible to staff; do not include private cost details.</div>
                                    </div>
                                </form>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary me-auto" data-bs-dismiss="modal">Close</button>
                                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reject-{{ $r->id }}">Reject</button>
                                <button type="submit" form="approve-form-{{ $r->id }}" class="btn btn-success">Approve product and stock</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @php
                $retryRejection = (string) old('rejection_request_id') === (string) $r->id;
            @endphp
            <div class="modal fade approval-modal" id="reject-{{ $r->id }}" tabindex="-1" aria-labelledby="reject-title-{{ $r->id }}" aria-hidden="true" data-reopen="{{ $retryRejection && $errors->any() ? 'true' : 'false' }}">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" data-unsaved="request rejection" method="POST" action="{{ route('stock-requests.reject', $r) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="rejection_request_id" value="{{ $r->id }}">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold" id="reject-title-{{ $r->id }}">Reject {{ $r->is_new_product ? 'product' : 'stock' }} request?</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="fw-semibold mb-1">{{ $r->product?->p_name ?? 'Product unavailable' }}</p>
                            <p class="text-muted small">{{ $r->is_new_product ? 'The product will remain inactive and no starting stock will be added.' : 'This requested stock change will not be applied.' }}</p>
                            <label for="reject-note-{{ $r->id }}" class="form-label">Reason (optional)</label>
                            <textarea id="reject-note-{{ $r->id }}" name="review_note" maxlength="255" class="form-control" rows="3" placeholder="Explain why this request is being rejected">{{ $retryRejection ? old('review_note') : '' }}</textarea>
                            @if ($retryRejection)
                                @error('review_note')<div class="small text-danger mt-2">{{ $message }}</div>@enderror
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Reject request</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-approval-photo]').forEach(image => {
            const fallback = () => {
                image.hidden = true;
                image.nextElementSibling.hidden = false;
            };
            image.addEventListener('error', fallback);
            if (image.complete && image.naturalWidth === 0) fallback();
        });
        const retryModal = document.querySelector('.approval-modal[data-reopen="true"]');
        if (retryModal) bootstrap.Modal.getOrCreateInstance(retryModal).show();
    });
    </script>
@endif
@endsection
