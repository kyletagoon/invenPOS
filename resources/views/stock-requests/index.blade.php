@extends('layouts.bootstrap')
@section('title', 'Stock approvals')

@section('content')
<div class="mb-3">
    <h2 class="mb-0">{{ $isAdmin ? 'Stock approvals' : 'My stock requests' }}</h2>
    <p class="text-muted mb-0">
        {{ $isAdmin ? 'Stock changes made by employees wait here until you approve them.' : 'Your stock changes wait for an admin to approve them.' }}
    </p>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

<table class="table table-striped align-middle">
    <thead>
        <tr>
            <th>Date</th><th>Product</th><th>Change</th><th>Requested by</th>
            <th>Reason</th><th>Status</th>@if ($isAdmin)<th></th>@endif
        </tr>
    </thead>
    <tbody>
        @forelse ($requests as $r)
            <tr>
                <td>{{ $r->created_at->format('M d, h:i A') }}</td>
                <td>{{ $r->product?->p_name ?? '-' }}</td>
                <td class="fw-bold {{ $r->quantity_change > 0 ? 'text-success' : 'text-danger' }}">
                    {{ sprintf('%+d', $r->quantity_change) }}
                </td>
                <td>{{ $r->requester?->name ?? '-' }}</td>
                <td>{{ $r->reason ?: '-' }}</td>
                <td>
                    @if ($r->status === 'pending')
                        <span class="badge bg-warning text-dark">Pending</span>
                    @elseif ($r->status === 'approved')
                        <span class="badge bg-success">Approved</span>
                    @else
                        <span class="badge bg-danger">Rejected</span>
                    @endif
                    @if ($r->reviewer)
                        <div class="small text-muted">by {{ $r->reviewer->name }}</div>
                    @endif
                    @if ($r->review_note)
                        <div class="small text-muted">{{ $r->review_note }}</div>
                    @endif
                </td>
                @if ($isAdmin)
                    <td class="text-end" style="min-width:300px">
                        @if ($r->status === 'pending')
                            <form method="POST" action="{{ route('stock-requests.approve', $r) }}" class="d-inline">
                                @csrf @method('PATCH')
                                <button class="btn btn-sm btn-success">Approve</button>
                            </form>
                            <form data-unsaved="stock request rejection" method="POST" action="{{ route('stock-requests.reject', $r) }}" class="d-inline-flex gap-1">
                                @csrf @method('PATCH')
                                <input name="review_note" class="form-control form-control-sm" style="width:130px" placeholder="Note (optional)">
                                <button class="btn btn-sm btn-outline-danger">Reject</button>
                            </form>
                        @endif
                    </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $isAdmin ? 7 : 6 }}" class="text-center text-muted py-4">No stock requests yet.</td></tr>
        @endforelse
    </tbody>
</table>

{{ $requests->links() }}
@endsection