@extends('layouts.bootstrap')
@section('title', 'Expenses')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h2 class="mb-0">Expenses</h2>
        <p class="text-muted mb-0">Money spent by the store, such as salary, snacks and cashouts. It appears in the reports and the daily Excel sheet.</p>
    </div>
    <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">Back to reports</a>
</div>

@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

@error('void_reason')<div class="alert alert-danger">{{ $message }}</div>@enderror
@error('cash_restored')<div class="alert alert-danger">{{ $message }}</div>@enderror

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Today</div>
        <div class="fs-4 fw-bold">₱{{ number_format($today, 2) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">{{ $from->format('M d') }} to {{ $to->format('M d, Y') }}</div>
        <div class="fs-4 fw-bold">₱{{ number_format($total, 2) }}</div>
    </div></div></div>
</div>

<div class="card mb-4"><div class="card-body">
    <h5>Add expense</h5>
    <div class="border rounded p-3 mb-3">
        <div class="small text-muted">Available cash on hand (today)</div>
        <div class="fs-4 fw-bold">₱{{ number_format($cashOnHand, 2) }}</div>
        <div class="small text-muted">Balance as of page load. The system rechecks the latest balance before saving.</div>
    </div>
    <form id="adminExpenseForm" data-cash-cents="{{ (int) round($cashOnHand * 100) }}" data-today="{{ today()->toDateString() }}" data-unsaved="new expense" method="POST" action="{{ route('expenses.store') }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-2">
            <label for="field-expenses-index-expense_date-1" class="form-label small mb-1">Date</label>
            <input id="field-expenses-index-expense_date-1" type="date" name="expense_date" value="{{ old('expense_date', now()->toDateString()) }}"
                   max="{{ now()->toDateString() }}" class="form-control @error('expense_date') is-invalid @enderror" required>
            @error('expense_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-2">
            <label for="field-expenses-index-expense_category-2" class="form-label small mb-1">Category</label>
            <select id="field-expenses-index-expense_category-2" name="expense_category" class="form-select @error('expense_category') is-invalid @enderror">
                <option value="">None</option>
                @foreach ($categories as $c)
                    <option value="{{ $c }}" @selected(old('expense_category') === $c)>{{ $c }}</option>
                @endforeach
            </select>
            @error('expense_category') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-3">
            <label for="field-expenses-index-beneficiary_id-3" class="form-label small mb-1">For who (beneficiaries)</label>
            <select id="field-expenses-index-beneficiary_id-3" name="beneficiary_id" class="form-select @error('beneficiary_id') is-invalid @enderror">
                <option value="">The store (no one in particular)</option>
                @foreach ($people as $p)
                    <option value="{{ $p->id }}" @selected((string) old('beneficiary_id') === (string) $p->id)>
                        {{ $p->name }} ({{ $p->hasRole('admin') ? 'Admin' : 'Staff' }})
                    </option>
                @endforeach
            </select>
            @error('beneficiary_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-3">
            <label for="field-expenses-index-description-4" class="form-label small mb-1">What was it for?</label>
            <input id="field-expenses-index-description-4" name="description" maxlength="255" value="{{ old('description') }}" placeholder="e.g. sahod / snack"
                   class="form-control @error('description') is-invalid @enderror" required>
            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-2">
            <label for="adminExpenseAmount" class="form-label small mb-1">Amount</label>
            <div class="input-group">
                <span class="input-group-text">₱</span>
                <input type="number" step="0.01" min="0.01" name="amount" id="adminExpenseAmount" max="{{ $cashOnHand }}" aria-describedby="adminExpenseCashFeedback" value="{{ old('amount') }}" placeholder="0.00"
                       class="form-control @error('amount') is-invalid @enderror" required>
            </div>
            @error('amount') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-12">
            <div id="adminExpenseCashFeedback" role="status" aria-live="polite" class="small mb-2"></div>
            <button id="adminExpenseSave" class="btn btn-success">Save expense</button>
        </div>
    </form>
</div></div>

<form method="GET" class="row g-2 align-items-end mb-3">
    <div class="col-md-3">
        <label for="field-expenses-index-from-5" class="form-label small mb-1">From</label>
        <input id="field-expenses-index-from-5" type="date" name="from" class="form-control" value="{{ $from->format('Y-m-d') }}">
    </div>
    <div class="col-md-3">
        <label for="field-expenses-index-to-6" class="form-label small mb-1">To</label>
        <input id="field-expenses-index-to-6" type="date" name="to" class="form-control" value="{{ $to->format('Y-m-d') }}">
    </div>
    <div class="col-md-2"><button class="btn btn-primary w-100">Show</button></div>
</form>

<p class="sc-table-hint px-3 pt-3">Swipe or scroll the table to see all columns and actions.</p>
<div class="table-responsive" tabindex="0" role="region" aria-label="Expenses table"><table class="table table-striped align-middle">
    <thead>
        <tr><th>Date</th><th>Category</th><th>Description</th><th>For</th><th>Recorded / approved by</th><th class="text-end">Amount</th><th>Reason / Remarks</th><th>Actions</th></tr>
    </thead>
    <tbody>
        @forelse ($expenses as $e)
            <tr>
                <td>{{ $e->expense_date->format('M d, Y') }}</td>
                <td>{{ $e->expense_category ?: '-' }}</td>
                <td>{{ $e->description }}</td>
                <td>{{ $e->beneficiary?->name ?? 'Store' }}</td>
                <td>
                    @if($e->expenseRequest)
                        <div>Approved by {{ $e->expenseRequest->reviewer?->name ?? '—' }}</div>
                        <div class="small text-muted">Requested by {{ $e->user?->name ?? '—' }}</div>
                    @else
                        {{ $e->user?->name ?? '—' }}
                    @endif
                </td>
                <td class="text-end">₱{{ number_format($e->amount, 2) }}</td>
                <td style="min-width: 10rem; overflow-wrap: anywhere;">{{ $e->voided_at ? ($e->void_reason ?? '—') : '—' }}</td>
                <td class="text-end">
                    @if ($e->voided_at)
                        <strong>Voided</strong> by {{ $e->voided_by_name }}
                        <br>{{ $e->voided_at->format('M d, Y g:i A') }}
                    @else
                        <details>
                            <summary class="text-danger">Void expense</summary>
                            <form method="POST" action="{{ route('expenses.void', $e) }}">
                                @csrf @method('PATCH')
                                <input class="form-control my-1" name="void_reason" aria-label="Reason for voiding expense" placeholder="Reason for voiding" required maxlength="255">
                                <label class="form-check text-start my-2">
                                    <input type="checkbox" name="cash_restored" value="1" class="form-check-input" required>
                                    <span class="form-check-label small">I confirm this cash never left the drawer or was returned on the original expense date. Voiding changes that day's cash and reports.</span>
                                </label>
                                <button class="btn btn-sm btn-outline-danger">Confirm void</button>
                            </form>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">No expenses in this range.</td></tr>
        @endforelse
    </tbody>
</table></div>

{{ $expenses->links() }}
<script src="{{ asset('js/frontend/expense-cash.js') }}?v={{ filemtime(public_path('js/frontend/expense-cash.js')) }}" defer></script>
@endsection


