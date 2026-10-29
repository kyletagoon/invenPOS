@extends('layouts.bootstrap')
@section('title', 'Activity')

@section('content')
@php
    $periods = ['today' => 'Today', 'week' => 'Last 7 days', 'month' => 'This month'];
    $badge = [
        'sale' => ['Sale', 'success'], 'void' => ['Void', 'danger'], 'stock' => ['Stock', 'primary'],
        'damaged' => ['Damaged', 'warning'], 'expense' => ['Expense', 'secondary'],
    ];
@endphp

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h2 class="mb-0">{{ $isAdmin ? 'Activity' : 'My activity' }}</h2>
        <p class="text-muted mb-0">
            {{ $person->name }} &middot; {{ $from->format('M d') }}@if (! $from->isSameDay($to)) to {{ $to->format('M d, Y') }}@else, {{ $to->format('Y') }}@endif
        </p>
    </div>

    <form method="GET" class="d-flex gap-2 flex-wrap">
        <input type="hidden" name="period" value="{{ $period }}">
        @if ($isAdmin)
            <select name="user_id" class="form-select" onchange="this.form.submit()">
                @foreach ($people as $p)
                    <option value="{{ $p->id }}" @selected($person->id === $p->id)>{{ $p->name }}</option>
                @endforeach
            </select>
        @endif
    </form>
</div>

<div class="mb-3 d-flex gap-2 flex-wrap">
    @foreach ($periods as $key => $label)
        <a class="btn btn-sm {{ $period === $key ? 'btn-dark' : 'btn-outline-secondary' }}"
           href="{{ route('activity.index', array_filter(['period' => $key, 'user_id' => $isAdmin ? $person->id : null])) }}">{{ $label }}</a>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Sales made</div>
        <div class="fs-4 fw-bold">{{ $summary['sales_count'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Sales total</div>
        <div class="fs-5 fw-bold">₱{{ number_format($summary['sales_total'], 2) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Pieces sold</div>
        <div class="fs-4 fw-bold">{{ $summary['pieces_sold'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Stock requests</div>
        <div class="fs-4 fw-bold">{{ $summary['stock_requests'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Damaged recorded</div>
        <div class="fs-4 fw-bold">{{ $summary['damaged'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-2"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Items removed (void)</div>
        <div class="fs-4 fw-bold">{{ $summary['voids'] }}</div>
    </div></div></div>
</div>

@forelse ($feed->groupBy(fn ($e) => $e['time']->format('Y-m-d')) as $day => $events)
    <h6 class="text-uppercase text-muted mt-4 mb-2">{{ \Carbon\Carbon::parse($day)->format('l, M d, Y') }}</h6>
    <div class="card mb-2"><ul class="list-group list-group-flush">
        @foreach ($events as $e)
            <li class="list-group-item d-flex align-items-start gap-3">
                <span class="text-muted small flex-shrink-0" style="width:70px">{{ $e['time']->format('h:i A') }}</span>
                <span class="badge bg-{{ $badge[$e['type']][1] }} flex-shrink-0" style="width:70px">{{ $badge[$e['type']][0] }}</span>
                <span class="flex-grow-1">
                    <span class="d-block">{{ $e['title'] }}</span>
                    @if ($e['detail'])<span class="d-block small text-muted">{{ $e['detail'] }}</span>@endif
                </span>
                @if ($e['amount'] !== null)
                    <span class="fw-semibold">₱{{ number_format($e['amount'], 2) }}</span>
                @endif
            </li>
        @endforeach
    </ul></div>
@empty
    <div class="text-center text-muted py-5">No activity in this period.</div>
@endforelse
@endsection