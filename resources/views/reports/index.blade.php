@extends('layouts.bootstrap')
@section('title', 'Sales & Reports')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Sales &amp; Reports</h2>
    <a href="{{ route('reports.export', request()->query()) }}" class="btn btn-dark">Export report (CSV)</a>
</div>

<form method="GET" class="row g-2 align-items-end mb-2">
    <div class="col-md-3">
        <label class="form-label">From</label>
        <input type="date" name="from" class="form-control" value="{{ $from->format('Y-m-d') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label">To</label>
        <input type="date" name="to" class="form-control" value="{{ $to->format('Y-m-d') }}">
    </div>
    <div class="col-md-2"><button class="btn btn-primary w-100">Generate</button></div>
</form>
<div class="mb-3">
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('reports.index', ['from' => now()->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">Today</a>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('reports.index', ['from' => now()->subDays(6)->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">Last 7 days</a>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('reports.index', ['from' => now()->startOfMonth()->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">This month</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Total sales</div>
        <div class="fs-4 fw-bold">PHP {{ number_format($summary['total'], 2) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Transactions</div>
        <div class="fs-4 fw-bold">{{ $summary['transactions'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Products sold</div>
        <div class="fs-4 fw-bold">{{ $summary['units'] }} <small class="text-muted">units</small></div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Discounts given</div>
        <div class="fs-4 fw-bold">PHP {{ number_format($summary['discounts'], 2) }}</div>
    </div></div></div>
</div>

<div class="card mb-4"><div class="card-body">
    <div class="d-flex justify-content-between">
        <h5>Sales overview</h5>
        <strong>PHP {{ number_format($week['sum'], 2) }} <small class="text-muted">last 7 days</small></strong>
    </div>
    <canvas id="weekChart" height="90"></canvas>
</div></div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card"><div class="card-body">
            <h5>Sales by date</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>Date</th><th>Transactions</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                    @forelse ($daily as $d)
                        <tr><td>{{ \Carbon\Carbon::parse($d->day)->format('M d, Y') }}</td><td>{{ $d->transactions }}</td><td class="text-end">{{ number_format($d->total, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body">
            <h5>Sales by staff</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>Staff</th><th>Transactions</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                    @forelse ($staff as $s)
                        <tr><td>{{ $s->staff }}</td><td>{{ $s->transactions }}</td><td class="text-end">{{ number_format($s->total, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        <div class="card mb-3"><div class="card-body">
            <h5>Payment totals</h5>
            <table class="table table-sm mb-0">
                <tbody>
                    @forelse ($payments as $p)
                        <tr><td>{{ ucfirst(str_replace('_', ' ', $p->method)) }}</td><td class="text-end">{{ number_format($p->total, 2) }}</td></tr>
                    @empty
                        <tr><td class="text-muted">No payments in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        <div class="card"><div class="card-body">
            <h5>Top products</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>Product</th><th>Units</th><th class="text-end">Revenue</th></tr></thead>
                <tbody>
                    @forelse ($top as $t)
                        <tr><td>{{ $t->name }}</td><td>{{ $t->units }}</td><td class="text-end">{{ number_format($t->revenue, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</div>

@include('reports._voids')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    new Chart(document.getElementById('weekChart'), {
        type: 'line',
        data: {
            labels: @json($week['labels']),
            datasets: [{
                data: @json($week['totals']),
                borderColor: '#B5483F',
                backgroundColor: 'rgba(181,72,63,0.15)',
                fill: true,
                tension: 0.3,
            }],
        },
        options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } },
    });
</script>
@endsection