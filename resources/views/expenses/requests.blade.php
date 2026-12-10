@extends('layouts.bootstrap')
@section('title', $admin ? 'Expense approvals' : 'Expenses')
@section('content')
<h2>{{ $admin ? 'Expense approvals' : 'Expenses' }}</h2>
<p class="text-muted">Request cash for store payments. Approval immediately releases cash from the drawer.</p>
@if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@if($admin)
<div class="alert alert-light border">Available cash on hand: <strong>₱{{ number_format($cashOnHand, 2) }}</strong> <span class="small text-muted">(rechecked at approval)</span></div>
@endif
@if(!$admin)
<div class="card mb-3"><div class="card-body">
    <h5>Request expense</h5>
    <form method="POST" action="{{ route('expense-requests.store') }}" class="row g-3" data-unsaved="expense request">
        @csrf
        <input type="hidden" name="request_id" value="{{ old('request_id', $requestId) }}">
        <div class="col-md-3"><label for="category" class="form-label">Category</label>
            <select id="category" name="expense_category" class="form-select" required>
                @foreach($categories as $category)<option @selected(old('expense_category', 'Other') === $category)>{{ $category }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3"><label for="amount" class="form-label">Amount (₱)</label>
            <input id="amount" type="number" name="amount" min="0.01" max="9999999" step="0.01" class="form-control" value="{{ old('amount') }}" required>
        </div>
        <div class="col-md-6"><label for="description" class="form-label">Reason / Remarks</label>
            <input id="description" name="description" maxlength="255" class="form-control" value="{{ old('description') }}" placeholder="Payment for delivered parcel" required>
        </div>
        <div><button class="btn btn-success">Request expense</button></div>
    </form>
</div></div>
@endif
<div class="card"><div class="table-responsive" tabindex="0" role="region" aria-label="Expense requests and approvals"><table class="table align-middle mb-0">
<thead><tr><th>Date</th>@if($admin)<th>Requested by</th>@endif<th>Reason / Remarks</th><th>Amount</th><th>Status</th><th>Review</th></tr></thead>
<tbody>
@forelse($requests as $row)
<tr>
<td>{{ $row->created_at->format('M d, Y g:i A') }}</td>
@if($admin)<td>{{ $row->requester?->name }}</td>@endif
<td>{{ $row->description }}<div class="small text-muted">{{ $row->expense_category }}</div></td>
<td>₱{{ number_format($row->amount, 2) }}</td>
<td>{{ $row->expense?->voided_at ? 'Voided' : ucfirst($row->status) }}</td>
<td>
@if($admin && $row->status === 'pending')
<form method="POST" action="{{ route('expense-requests.approve', $row) }}" class="d-flex flex-column gap-2 mb-2"
    data-confirm="Release ₱{{ number_format($row->amount, 2) }} for {{ $row->description }}? Estimated remaining cash: ₱{{ number_format($cashOnHand - (float) $row->amount, 2) }}. The latest balance will be checked."
    data-confirm-title="Confirm expense approval" data-confirm-ok="Approve expense" data-confirm-class="btn-success">
    @csrf @method('PATCH')
    <label class="visually-hidden" for="note-{{ $row->id }}">Approval remarks</label>
    <input id="note-{{ $row->id }}" class="form-control" name="review_note" maxlength="255" placeholder="Approval remarks (optional)">
    <button class="btn btn-success btn-sm" @disabled((float) $row->amount > $cashOnHand)>Approve &amp; release cash</button>
    @if((float) $row->amount > $cashOnHand)<small class="text-danger">Insufficient cash. Refresh after cash becomes available.</small>@endif
</form>
<form method="POST" action="{{ route('expense-requests.reject', $row) }}" class="d-flex flex-column gap-2"
    data-confirm="Reject this expense request?" data-confirm-title="Confirm rejection" data-confirm-ok="Reject expense">
    @csrf @method('PATCH')
    <input class="form-control" name="review_note" maxlength="255" placeholder="Rejection reason" aria-label="Rejection reason" required>
    <button class="btn btn-outline-danger btn-sm">Reject</button>
</form>
@elseif(!$admin && $row->status === 'pending')
<form method="POST" action="{{ route('expense-requests.cancel', $row) }}" data-confirm="Cancel this pending expense request?" data-confirm-ok="Cancel request">
    @csrf @method('PATCH')
    <button class="btn btn-outline-secondary btn-sm">Cancel request</button>
</form>
@else
{{ $row->review_note ?? '—' }}
@if($row->reviewer)<div class="small text-muted">{{ $row->reviewer->name }} · {{ $row->reviewed_at?->format('M d, Y g:i A') }}</div>@endif
@if($row->expense?->voided_at)<div class="small text-muted">{{ $row->expense->void_reason }}</div>@endif
@endif
</td>
</tr>
@empty<tr><td colspan="{{ $admin ? 6 : 5 }}" class="text-center text-muted">No expense requests yet.</td></tr>@endforelse
</tbody></table></div></div>
<div class="mt-3">{{ $requests->links() }}</div>
@endsection

