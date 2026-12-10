@extends('layouts.bootstrap')
@section('title', 'Dashboard')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/dashboard.css') }}">

@php
    use Illuminate\Support\Str;

    // Greeting by Philippine time
    $hour = now('Asia/Manila')->hour;
    $greet = $hour < 12 ? 'Good Morning!' : ($hour < 18 ? 'Good Afternoon!' : 'Good Evening!');
@endphp

{{-- Header --}}
<div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-4">
    <div>
        <div class="sc-eyebrow">{{ now('Asia/Manila')->format('l, F j') }}</div>
        <h2 class="mb-1">Welcome back, {{ auth()->user()->name }}.</h2>
        <div class="text-muted">{{ $isAdmin ? "Here’s what’s happening at Style Scout today." : "Your sales, cash remittances, and requests today." }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('exchange.index') }}" class="btn btn-outline-dark">Exchange</a>
        @if ($isAdmin)
            <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#addPaymentType">Add payment</button>
        @endif
        <a href="{{ route('products.create') }}" class="btn btn-outline-dark">Add product</a>
        <button type="button" id="dashScan" class="btn btn-dark d-inline-flex align-items-center gap-2" aria-label="Scan product or receipt QR code" title="Scan product or receipt QR code">
            @include('partials.qr-icon') Scan
        </button>
    </div>
</div>

@if ($isAdmin)
    @if (session('payment_type_status'))
        <div class="alert alert-success" role="status">{{ session('payment_type_status') }}</div>
    @endif
    @include('partials.payment-types-modal')
@endif

<div class="sc-dashboard-overview">
    <section class="sc-checkout-panel" aria-labelledby="posLaunchTitle">
        <div class="sc-checkout-icon" aria-hidden="true"><img src="{{ asset('images/ui/menu-pos.svg') }}" alt=""></div>
        <div class="sc-checkout-kicker">Sales counter</div>
        <h3 id="posLaunchTitle">Point of sale</h3>
        <p>Start a sale, take payment, and print a receipt.</p>
        <a href="{{ route('pos.index') }}" class="btn sc-checkout-button stretched-link">Start new sale <span aria-hidden="true">→</span></a>
    </section>

{{-- Number cards (all clickable) --}}
<div class="sc-dashboard-stats {{ $isAdmin ? 'sc-dashboard-stats-admin' : 'sc-dashboard-stats-staff' }}">
@if ($isAdmin)
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-sales" href="{{ route('receipts.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Sales today</span><span class="ico">₱</span></div>
        <div class="val">₱{{ number_format($today['total'], 2) }}</div>
        <div class="sub">{{ $today['transactions'] }} {{ Str::plural('transaction', $today['transactions']) }}</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat view-c-0f766e" href="{{ route('reports.index', ['from' => today()->format('Y-m-d'), 'to' => today()->format('Y-m-d')]) }}#cash" ><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Cash on hand</span><span class="ico">◎</span></div>
        <div class="val">₱{{ number_format($cashToday['on_hand'], 2) }}</div>
        <div class="sub">Opened with ₱{{ number_format($cashToday['opening'], 2) }}</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-stock" href="{{ route('products.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Stock on hand</span><span class="ico">▤</span></div>
        <div class="val">{{ number_format($stockUnits) }}</div>
        <div class="sub">{{ Str::plural('Piece', $stockUnits) }} in total</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-warning" href="{{ route('low-stock.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Low stock</span><span class="ico">!</span></div>
        <div class="val">{{ $lowStockTotal }}</div>
        <div class="sub">{{ Str::plural('Product', $lowStockTotal) }} to restock</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-damage" href="{{ route('damaged.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Damaged products</span><span class="ico">!</span></div>
        <div class="val">Review</div>
        <div class="sub">Record and review damage</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-requests" href="{{ route('stock-requests.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Pending approvals</span><span class="ico">✓</span></div>
        <div class="val">{{ $pendingApprovals }}</div>
        <div class="sub">Stock {{ Str::plural('request', $pendingApprovals) }} waiting</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-requests" href="{{ route('admin.expense-approvals.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Pending expense approvals</span><span class="ico">₱</span></div>
        <div class="val">{{ $pendingExpenseApprovals }}</div>
        <div class="sub">Cash requests waiting</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat sc-stat-expenses" href="{{ route('expenses.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Expenses today</span><span class="ico">−</span></div>
        <div class="val">₱{{ number_format($expensesToday, 2) }}</div>
        <div class="sub">Recorded today</div>
    </div></div></a></div>
@else
    <div class="col-6 col-lg-3"><a class="stat sc-stat-sales" href="{{ route('receipts.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">My sales today</span><span class="ico">₱</span></div>
        <div class="val">₱{{ number_format($mine['sales_total'], 2) }}</div>
        <div class="sub">{{ $mine['sales_count'] }} completed {{ Str::plural('sale', $mine['sales_count']) }} · Includes my exchange top-ups</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat sc-stat-pieces" href="{{ route('activity.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Pieces sold</span><span class="ico">#</span></div>
        <div class="val">{{ $mine['pieces_sold'] }}</div>
        <div class="sub">Sold today</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat sc-stat-requests" href="{{ route('stock-requests.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">My pending requests</span><span class="ico">…</span></div>
        <div class="val">{{ $myPending }}</div>
        <div class="sub">View my requests and approval decisions</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat sc-stat-requests" href="{{ route('expense-requests.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">My pending expenses</span><span class="ico">₱</span></div>
        <div class="val">{{ $myPendingExpenses }}</div>
        <div class="sub">Cash requests awaiting approval</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat sc-stat-warning" href="{{ route('low-stock.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Low stock</span><span class="ico">!</span></div>
        <div class="val">{{ $lowStockTotal }}</div>
        <div class="sub">{{ Str::plural('Product', $lowStockTotal) }} to restock</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat sc-stat-stock" href="{{ route('products.index') }}"><div class="card h-100"><div class="card-body p-3">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="lbl">Stock on hand</span><span class="ico">▤</span></div>
        <div class="val">{{ number_format($stockUnits) }}</div><div class="sub">Pieces in inventory</div>
    </div></div></a></div>
@endif
</div>
</div>

{{-- Low stock panel (shared) --}}
@php ob_start(); @endphp
<div class="card h-100"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
        <h5 class="mb-0">Low-stock products</h5>
        <a href="{{ route('low-stock.index') }}" class="btn btn-sm btn-outline-secondary">View all</a>
    </div>
    @forelse ($lowStock as $p)
        <div class="sc-low-stock-row d-flex flex-wrap justify-content-between align-items-center gap-2 border-top py-2">
            <div class="sc-low-stock-name">{{ $p->p_name }}<div class="text-muted small">{{ $p->sku }} · {{ $p->p_quantity }} left</div></div>
            <a href="{{ route('products.index', ['q' => $p->sku, 'restock' => $p->id]) }}" class="btn btn-sm btn-outline-secondary">{{ $isAdmin ? 'Add stock' : 'Request restock' }}</a>
        </div>
    @empty
        <p class="text-muted mb-0">Nothing is low on stock.</p>
    @endforelse
</div></div>
@php $lowPanel = ob_get_clean(); @endphp

@if ($isAdmin)
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card h-100"><div class="card-body">
                <div class="sc-sales-heading">
                    <div><h5 class="mb-1">Sales overview</h5><div id="salesRange" class="small text-muted">{{ $week['range_label'] }}</div></div>
                    <div class="sc-sales-total"><strong id="salesTotal">₱{{ number_format($week['sum'], 2) }}</strong><span id="salesPeriodLabel" class="small text-muted">{{ $week['period_label'] }}</span></div>
                </div>
                <form id="salesOverviewForm" action="{{ route('dashboard') }}" method="GET" class="sc-sales-filters">
                    <div class="sc-sales-period">
                        <label for="salesPeriod" class="form-label">Period</label>
                        <select id="salesPeriod" name="sales_period" class="form-select">
                            <option value="week" @selected($week['period'] === 'week')>Last 7 days</option>
                            <option value="month" @selected($week['period'] === 'month')>This month</option>
                            <option value="year" @selected($week['period'] === 'year')>This year</option>
                            <option value="custom" @selected($week['period'] === 'custom')>Custom dates</option>
                        </select>
                    </div>
                    <div id="salesCustomDates" @class(['sc-sales-dates', 'd-none' => $week['period'] !== 'custom'])>
                        <div><label for="salesFrom" class="form-label">From</label><input id="salesFrom" name="sales_from" type="date" class="form-control" value="{{ $week['from'] }}" max="{{ today()->toDateString() }}" @disabled($week['period'] !== 'custom') required></div>
                        <div><label for="salesTo" class="form-label">To</label><input id="salesTo" name="sales_to" type="date" class="form-control" value="{{ $week['to'] }}" max="{{ today()->toDateString() }}" @disabled($week['period'] !== 'custom') required></div>
                    </div>
                    <button id="salesApply" type="submit" class="btn btn-dark">Apply</button>
                </form>
                <div id="salesError" class="alert alert-danger small py-2 d-none" role="alert"></div>
                <div id="salesLoading" class="small text-muted mb-2 d-none" role="status">Updating sales overview…</div>
                <div class="sc-sales-chart"><canvas id="weekChart" role="img" aria-label="Sales revenue for {{ $week['period_label'] }}"></canvas></div>
                <div id="salesEmpty" @class(['small text-muted mt-2', 'd-none' => $week['sum'] != 0])>No sales revenue recorded for this period.</div>
                <div class="small text-muted mt-2">Includes completed sales and exchange top-ups. Custom ranges support up to 366 days.</div>
            </div></div>
        </div>
        <div class="col-lg-4">{!! $lowPanel !!}</div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">Team today</h5>
                    <a href="{{ route('activity.index') }}" class="btn btn-sm btn-outline-secondary">Full activity</a>
                </div>
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Name</th><th class="text-end">Sales</th><th class="text-end">Total</th><th class="text-end">Requests</th><th class="text-end">Voids</th><th class="text-end">Remitted</th></tr></thead>
                    <tbody>
                    @foreach ($team as $row)
                        <tr>
                            <td><a href="{{ route('activity.index', ['user_id' => $row['user']->id]) }}" class="btn btn-sm btn-outline-secondary sc-person-link">{{ $row['user']->name }}</a></td>
                            <td class="text-end">{{ $row['s']['sales_count'] }}</td>
                            <td class="text-end">₱{{ number_format($row['s']['sales_total'], 2) }}</td>
                            <td class="text-end">{{ $row['s']['stock_requests'] }}</td>
                            <td class="text-end">{{ $row['s']['voids'] }}</td>
                            <td class="text-end">₱{{ number_format($remitByUser[$row['user']->id] ?? 0, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                @if ($cashToday['has_row'] && $cashToday['user'])
                    <div class="text-muted small mt-2">Today's drawer was opened by {{ $cashToday['user'] }}.</div>
                @endif
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100"><div class="card-body">
                <h5>Recent activity</h5>
                @include('dashboard._feed', ['events' => $teamFeed])
            </div></div>
        </div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Recent receipts</h5>
            <a href="{{ route('receipts.index') }}" class="btn btn-sm btn-outline-secondary">All receipts</a>
        </div>
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Receipt</th><th>When</th><th>Cashier</th><th class="text-end">Total</th><th></th></tr></thead>
            <tbody>
            @forelse ($recentReceipts as $s)
                <tr>
                    <td class="fw-semibold">{{ $s->receipt_no }}</td>
                    <td>{{ $s->created_at->format('M d, h:i A') }}</td>
                    <td>{{ $s->cashier->name ?? '-' }}</td>
                    <td class="text-end">₱{{ number_format($s->total, 2) }}</td>
                    <td class="text-end"><a href="{{ route('pos.receipt', ['sale' => $s, 'copy' => 1]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">View receipt</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No sales yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div></div>
@else
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">My activity today</h5>
                    <a href="{{ route('activity.index') }}" class="btn btn-sm btn-outline-secondary">See week and month</a>
                </div>
                @include('dashboard._feed', ['events' => $myFeed])
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="stack d-flex flex-column gap-3">
                <div class="card"><div class="card-body">
                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-2">
                        <h5 class="mb-0">My cash today</h5>
                        <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#remitModal">Remit cash</button>
                    </div>
                    <div class="d-flex justify-content-between border-top py-2">
                        <span>Cash I collected</span><strong>₱{{ number_format($myCashCollected, 2) }}</strong>
                    </div>
                    <div class="d-flex justify-content-between border-top py-2">
                        <span>Remitted by me</span><strong>₱{{ number_format($myRemitted, 2) }}</strong>
                    </div>
                    <div class="text-muted small">Your cash collections include sales and exchange top-ups. Remittances may include cash from the shared drawer.</div>
                </div></div>
                {!! $lowPanel !!}
            </div>
        </div>
    </div>
@endif

@php
$frontend_dashboard = [
    'receiptsUrl' => route('receipts.index'),
    'exchangeUrl' => route('exchange.index'),
    'lookupUrl' => route('products.lookup'),
    'productsUrl' => route('products.index')
];
@endphp
<script type="application/json">@json($frontend_dashboard)</script>
<script src="{{ asset('js/frontend/dashboard.js') }}"></script>

@if ($isAdmin)
<script src="{{ asset('vendor/chartjs/4.4.3/chart.umd.js') }}"></script>
@php
$frontend_dashboard_chart = [
    'overview' => $week,
    'url' => route('dashboard')
];
@endphp
<script src="{{ asset('js/frontend/chart-theme.js') }}"></script>
<script type="application/json">@json($frontend_dashboard_chart)</script>
<script src="{{ asset('js/frontend/dashboard-chart.js') }}"></script>
@endif
@endsection

