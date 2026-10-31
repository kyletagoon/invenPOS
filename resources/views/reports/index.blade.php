@extends('layouts.bootstrap')
@section('title', 'Sales & Reports')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h2 class="mb-0">Sales &amp; Reports</h2>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('expenses.index') }}" class="btn btn-outline-dark">Expenses</a>
        <a href="{{ route('reports.daily-sheet', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-success">Export Reports</a>
    </div>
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

<div class="row g-3 mb-3">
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
        <div class="fs-4 fw-bold">{{ $summary['units'] }} <small class="text-muted">{{ $summary['units'] == 1 ? 'pc' : 'pcs' }}</small></div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Discounts given</div>
        <div class="fs-4 fw-bold">PHP {{ number_format($summary['discounts'], 2) }}</div>
    </div></div></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Gross profit</div>
        <div class="fs-4 fw-bold {{ $summary['gross_profit'] < 0 ? 'text-danger' : 'text-success' }}">PHP {{ number_format($summary['gross_profit'], 2) }}</div>
        <div class="text-muted small">Sales without VAT − cost of items</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Expenses</div>
        <div class="fs-4 fw-bold">PHP {{ number_format($summary['expenses'], 2) }}</div>
        <div class="text-muted small"><a href="{{ route('expenses.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">View or add</a></div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Net profit</div>
        <div class="fs-4 fw-bold {{ $summary['net_profit'] < 0 ? 'text-danger' : 'text-success' }}">PHP {{ number_format($summary['net_profit'], 2) }}</div>
        <div class="text-muted small">Gross profit − expenses</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">VAT collected</div>
        <div class="fs-4 fw-bold">PHP {{ number_format($summary['vat'], 2) }}</div>
        <div class="text-muted small">Included in total sales</div>
    </div></div></div>
</div>

{{-- Cash drawer --}}
<div class="d-flex justify-content-between align-items-end mb-2">
    <h5 class="mb-0">Cash drawer</h5>
    <span class="text-muted small">As of {{ $cash['date']->format('M d, Y') }}</span>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-lg"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Opening balance</div>
        <div class="fs-5 fw-bold">PHP {{ number_format($cash['opening'], 2) }}</div>
        <div class="text-muted small">{{ $cash['has_row'] ? 'Confirmed at login' : 'Carried over (not confirmed yet)' }}</div>
    </div></div></div>
    <div class="col-6 col-lg"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Cash sales</div>
        <div class="fs-5 fw-bold text-success">+ PHP {{ number_format($cash['sales'], 2) }}</div>
        <div class="text-muted small">Cash payments only</div>
    </div></div></div>
    <div class="col-6 col-lg"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Expenses paid</div>
        <div class="fs-5 fw-bold text-danger">− PHP {{ number_format($cash['expenses'], 2) }}</div>
        <div class="text-muted small">Recorded expenses</div>
    </div></div></div>
    <div class="col-6 col-lg"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Remitted</div>
        <div class="fs-5 fw-bold text-danger">− PHP {{ number_format($cash['remitted'], 2) }}</div>
        <div class="text-muted small">Handed over</div>
    </div></div></div>
    <div class="col-12 col-lg"><div class="card h-100 border-dark"><div class="card-body">
        <div class="text-muted small">Cash on hand</div>
        <div class="fs-4 fw-bold {{ $cash['on_hand'] < 0 ? 'text-danger' : '' }}">PHP {{ number_format($cash['on_hand'], 2) }}</div>
        <div class="text-muted small">Becomes tomorrow's opening balance</div>
    </div></div></div>
</div>

<div class="card mb-4"><div class="card-body">
    <h5>Daily cash</h5>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr>
            <th>Date</th><th class="text-end">Opening</th><th class="text-end">Cash sales</th><th class="text-end">Expenses</th>
            <th class="text-end">Remitted</th><th class="text-end">Cash on hand</th><th class="text-end">Opening difference</th><th>Opened by</th>
        </tr></thead>
        <tbody>
            @forelse ($cashDays as $d)
                <tr>
                    <td>{{ $d['date']->format('M d, Y') }}</td>
                    <td class="text-end">{{ number_format($d['opening'], 2) }}</td>
                    <td class="text-end">{{ number_format($d['sales'], 2) }}</td>
                    <td class="text-end">{{ number_format($d['expenses'], 2) }}</td>
                    <td class="text-end">{{ number_format($d['remitted'], 2) }}</td>
                    <td class="text-end fw-semibold">{{ number_format($d['on_hand'], 2) }}</td>
                    <td class="text-end">
                        @if ($d['difference'] === null)
                            <span class="text-muted">First day</span>
                        @elseif (abs($d['difference']) < 0.01)
                            <span class="text-muted">Matched</span>
                        @else
                            <span class="{{ $d['difference'] < 0 ? 'text-danger' : 'text-success' }} fw-semibold">{{ $d['difference'] > 0 ? '+' : '−' }}{{ number_format(abs($d['difference']), 2) }}</span>
                            @if ($d['note'])<div class="small text-muted">{{ $d['note'] }}</div>@endif
                        @endif
                    </td>
                    <td>{{ $d['user'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-muted">No opening balance was recorded in this range.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div></div>

<div class="card mb-4"><div class="card-body">
    <h5>Remittances</h5>
    <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>When</th><th>Recorded by</th><th>Note</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
            @forelse ($remittances as $r)
                <tr>
                    <td>{{ $r->remitted_at->format('M d, Y h:i A') }}</td>
                    <td>{{ $r->user->name ?? '-' }}</td>
                    <td>{{ $r->note }}</td>
                    <td class="text-end">{{ number_format($r->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">No remittances in this range.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div></div>

<div class="card mb-4"><div class="card-body">
    <div class="d-flex justify-content-between">
        <h5>Sales overview</h5>
        <strong>PHP {{ number_format($week['sum'], 2) }} <small class="text-muted">last 7 days</small></strong>
    </div>
    <canvas id="weekChart" height="90"></canvas>
</div></div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card mb-3"><div class="card-body">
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

        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between">
                <h5>Expenses</h5>
                <a href="{{ route('expenses.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="small">Manage</a>
            </div>
            <table class="table table-sm mb-0">
                <thead><tr><th>Date</th><th>Description</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    @forelse ($expenseList as $e)
                        <tr>
                            <td>{{ $e->expense_date->format('M d') }}</td>
                            <td>{{ $e->description }} @if ($e->expense_category)<span class="text-muted small">({{ $e->expense_category }})</span>@endif</td>
                            <td class="text-end">{{ number_format($e->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No expenses in this range.</td></tr>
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
        <div class="card mb-3"><div class="card-body">
            <h5>Most bought items</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>Product</th><th>Pieces</th><th class="text-end">Revenue</th></tr></thead>
                <tbody>
                    @forelse ($top as $t)
                        <tr><td>{{ $t->name }}</td><td>{{ $t->units }}</td><td class="text-end">{{ number_format($t->revenue, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
        <div class="card"><div class="card-body">
            <h5>Most bought categories</h5>
            <table class="table table-sm mb-0">
                <thead><tr><th>Category</th><th>Pieces</th><th class="text-end">Revenue</th></tr></thead>
                <tbody>
                    @forelse ($topCategories as $c)
                        <tr><td>{{ $c->name }}</td><td>{{ $c->units }}</td><td class="text-end">{{ number_format($c->revenue, 2) }}</td></tr>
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