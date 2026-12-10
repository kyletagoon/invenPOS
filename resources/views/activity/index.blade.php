@extends('layouts.bootstrap')
@section('title', $isAdmin ? 'Activity' : 'My activity')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/activity.css') }}">
@php
    $periods = [
        'today' => 'Today', 
        'week' => 'Last 7 days', 
        'month' => 'This month',
        'last_month' => 'Last Month',
        '3_months' => 'Last 3 Months',
        '6_months' => 'Last 6 Months',
        'this_year' => 'This Year',
        'all_time' => 'All Time'
    ];
    $badge = [
        'sale' => ['Sale', 'success'], 
        'void' => ['Void', 'danger'], 
        'stock' => ['Stock', 'primary'],
        'damaged' => ['Damaged', 'warning'], 
        'expense' => ['Expense', 'secondary'],
        'remittance' => ['Remittance', 'secondary'],
        'exchange' => ['Exchange', 'exchange'],
    ];
@endphp

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
    <div>
        <h2 class="mb-0">{{ $isAdmin ? 'Activity' : 'My activity' }}</h2>
        <p class="text-muted mb-0">
            {{ $person ? $person->name : 'All Employees' }} &middot; 
            @if($period === 'all_time')
                All Time
            @else
                {{ $from->format('M d') }}@if (! $from->isSameDay($to)) to {{ $to->format('M d, Y') }}@else, {{ $to->format('Y') }}@endif
            @endif
        </p>
    </div>

    <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
        @if ($isAdmin)
            <div>
                <label for="field-activity-index-user_id-1" class="form-label small mb-1 text-muted">Employee</label>
                <select id="field-activity-index-user_id-1" name="user_id" class="form-select" data-change="submit">
                    <option value="all" @selected(!$person)>All Employees</option>
                    @foreach ($people as $p)
                        <option value="{{ $p->id }}" @selected($person && $person->id === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        
        <div>
            <label for="field-activity-index-period-2" class="form-label small mb-1 text-muted">Time Period</label>
            <select id="field-activity-index-period-2" name="period" class="form-select" data-change="submit">
                @foreach ($periods as $key => $label)
                    <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </form>
</div>

<div class="row g-3 mb-4 sc-activity-stats">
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
        <div class="text-muted small">Voided sales</div>
        <div class="fs-4 fw-bold">{{ $summary['voids'] }}</div>
    </div></div></div>
</div>

@forelse ($feed->groupBy(fn ($e) => $e['time']->format('Y-m-d')) as $day => $events)
    <h6 class="text-uppercase text-muted mt-4 mb-2">{{ \Carbon\Carbon::parse($day)->format('l, M d, Y') }}</h6>
    <div class="card mb-2"><ul class="list-group list-group-flush">
        @foreach ($events as $e)
            <li class="list-group-item sc-activity-row py-3">
                <span class="text-muted small sc-activity-time" >{{ $e['time']->format('h:i A') }}</span>
                <span class="badge bg-{{ $badge[$e['type']][1] }} sc-activity-type" >{{ $badge[$e['type']][0] }}</span>
                
                <div class="d-flex align-items-start gap-2 sc-activity-person" >
                    @if(!empty($e['user_model']))
                        @include('partials.avatar', ['user' => $e['user_model'], 'size' => 26])
                        <span class="fw-semibold sc-activity-name" title="{{ $e['user_model']->name }}">
                            {{ $e['user_model']->name }}
                        </span>
                    @endif
                </div>

                <div class="sc-activity-details">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span>{{ $e['title'] }}</span>
                        
                        @if(!empty($e['url']) && $e['type'] === 'exchange')
                            <a href="{{ $e['url'] }}" target="_blank" class="btn btn-sm btn-outline-exchange d-inline-flex align-items-center justify-content-center px-2 view-font-size-0-75rem" >
                                 View Exchange
                            </a>
                        @endif
                    </div>
                    
                    @if ($e['detail'])<div class="small text-muted mt-1">{{ $e['detail'] }}</div>@endif
                    @if (filled($e['remarks'] ?? null))
                        <div class="small mt-1" style="overflow-wrap: anywhere; white-space: pre-wrap;"><strong>Remarks:</strong> {{ $e['remarks'] }}</div>
                    @endif
                </div>
                
                <div class="fw-semibold text-end sc-activity-amount" >
                    @if ($e['amount'] !== null)
                        ₱{{ number_format($e['amount'], 2) }}
                    @endif
                </div>
            </li>
        @endforeach
    </ul></div>
@empty
    <div class="text-center text-muted py-5">No activity in this period.</div>
@endforelse
{{ $feed->links() }}
@endsection
