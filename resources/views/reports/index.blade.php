@extends('layouts.bootstrap')
@section('title', 'Sales & Reports')

@section('content')
<style>
    .kpi .lbl { font-size: .72rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6c757d; }
    .kpi .val { font-size: 1.6rem; font-weight: 700; line-height: 1.2; }
    .kpi .sub { font-size: .82rem; color: #8a8f94; }
    .nav-tabs .nav-link { color: #555; }
    .nav-tabs .nav-link.active { font-weight: 600; color: #212529; }
    .brk > div { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: .5rem 0; border-top: 1px solid #eee; }
    .brk > div:first-child { border-top: 0; }
    .brk > div.total { border-top: 2px solid #212529; margin-top: .25rem; padding-top: .75rem; font-size: 1.15rem; font-weight: 700; }
    .brk .amt { white-space: nowrap; font-variant-numeric: tabular-nums; }
    table.dc th, table.dc td { white-space: nowrap; }
    table.dc td.note { white-space: normal; min-width: 160px; }
</style>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h2 class="mb-0">Sales &amp; Reports</h2>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('expenses.index') }}" class="btn btn-outline-dark">Expenses</a>
        <a href="{{ route('reports.daily-sheet', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-success">Export Reports</a>
    </div>
</div>

<form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div>
        <label class="form-label small mb-1">From</label>
        <input type="date" name="from" class="form-control" value="{{ $from->format('Y-m-d') }}">
    </div>
    <div>
        <label class="form-label small mb-1">To</label>
        <input type="date" name="to" class="form-control" value="{{ $to->format('Y-m-d') }}">
    </div>
    <button class="btn btn-primary">Generate</button>
    <div class="ms-md-2 d-flex gap-1">
        <a class="btn btn-outline-secondary" href="{{ route('reports.index', ['from' => now()->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">Today</a>
        <a class="btn btn-outline-secondary" href="{{ route('reports.index', ['from' => now()->subDays(6)->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">Last 7 days</a>
        <a class="btn btn-outline-secondary" href="{{ route('reports.index', ['from' => now()->startOfMonth()->format('Y-m-d'), 'to' => now()->format('Y-m-d')]) }}">This month</a>
    </div>
</form>

{{-- Headline numbers --}}
<div class="row g-3 mb-4 kpi">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="lbl mb-1">Total sales</div>
        <div class="val">₱{{ number_format($summary['total'], 2) }}</div>
        <div class="sub">{{ $summary['units'] }} {{ $summary['units'] == 1 ? 'piece' : 'pieces' }} sold</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="lbl mb-1">Transactions</div>
        <div class="val">{{ $summary['transactions'] }}</div>
        <div class="sub">Completed sales</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="lbl mb-1">Net profit</div>
        <div class="val {{ $summary['net_profit'] < 0 ? 'text-danger' : 'text-success' }}">₱{{ number_format($summary['net_profit'], 2) }}</div>
        <div class="sub">Gross profit − expenses</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100 border-dark"><div class="card-body">
        <div class="lbl mb-1">Cash on hand</div>
        <div class="val {{ $cash['on_hand'] < 0 ? 'text-danger' : '' }}">₱{{ number_format($cash['on_hand'], 2) }}</div>
        <div class="sub">As of {{ $cash['date']->format('M d, Y') }}</div>
    </div></div></div>
</div>

{{-- Tabs --}}
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab">Overview</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#cash" type="button" role="tab">Cash drawer</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#products" type="button" role="tab">Products</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#expenses" type="button" role="tab">Expenses and voids</button></li>
</ul>

<div class="tab-content">

    {{-- OVERVIEW --}}
    <div class="tab-pane fade show active" id="overview" role="tabpanel">
        <div class="row g-3 mb-3">
            <div class="col-lg-8">
                <div class="card h-100"><div class="card-body">
                    <div class="d-flex justify-content-between flex-wrap">
                        <h5>Sales overview</h5>
                        <strong>₱{{ number_format($week['sum'], 2) }} <small class="text-muted">last 7 days</small></strong>
                    </div>
                    <canvas id="weekChart" height="120"></canvas>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100"><div class="card-body">
                    <h5>Profit breakdown</h5>
                    <div class="brk">
                        <div><span>Total sales</span><span class="amt">₱{{ number_format($summary['total'], 2) }}</span></div>
                        <div><span class="text-muted">VAT included</span><span class="amt text-muted">₱{{ number_format($summary['vat'], 2) }}</span></div>
                        <div><span class="text-muted">Discounts given</span><span class="amt text-muted">₱{{ number_format($summary['discounts'], 2) }}</span></div>
                        <div><span>Gross profit</span><span class="amt {{ $summary['gross_profit'] < 0 ? 'text-danger' : 'text-success' }}">₱{{ number_format($summary['gross_profit'], 2) }}</span></div>
                        <div><span>Expenses</span><span class="amt">− ₱{{ number_format($summary['expenses'], 2) }}</span></div>
                        <div class="total"><span>Net profit</span><span class="amt {{ $summary['net_profit'] < 0 ? 'text-danger' : 'text-success' }}">₱{{ number_format($summary['net_profit'], 2) }}</span></div>
                    </div>
                    <div class="text-muted small mt-2">Gross profit = sales without VAT − cost of items.</div>
                </div></div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card h-100"><div class="card-body">
                    <h5>Sales by date</h5>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Date</th><th class="text-end">Sales</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($daily as $d)
                                <tr><td>{{ \Carbon\Carbon::parse($d->day)->format('M d, Y') }}</td><td class="text-end">{{ $d->transactions }}</td><td class="text-end">{{ number_format($d->total, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100"><div class="card-body">
                    <h5>Sales by staff</h5>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Staff</th><th class="text-end">Sales</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($staff as $s)
                                <tr><td>{{ $s->staff }}</td><td class="text-end">{{ $s->transactions }}</td><td class="text-end">{{ number_format($s->total, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100"><div class="card-body">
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
            </div>
        </div>
    </div>

    {{-- CASH DRAWER --}}
    <div class="tab-pane fade" id="cash" role="tabpanel">
        <div class="row g-3 mb-3">
            <div class="col-lg-5">
                <div class="card h-100"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-baseline mb-2">
                        <h5 class="mb-0">Cash count</h5>
                        <span class="text-muted small">{{ $cash['date']->format('M d, Y') }}</span>
                    </div>
                    <div class="brk">
                        <div>
                            <span>Opening balance
                                <span class="d-block small text-muted">{{ $cash['has_row'] ? 'Confirmed at login' : 'Carried over, not confirmed yet' }}</span>
                            </span>
                            <span class="amt">₱{{ number_format($cash['opening'], 2) }}</span>
                        </div>
                        <div><span>Cash sales</span><span class="amt text-success">+ ₱{{ number_format($cash['sales'], 2) }}</span></div>
                        <div><span>Expenses</span><span class="amt text-danger">− ₱{{ number_format($cash['expenses'], 2) }}</span></div>
                        <div><span>Remitted</span><span class="amt text-danger">− ₱{{ number_format($cash['remitted'], 2) }}</span></div>
                        <div class="total"><span>Cash on hand</span><span class="amt {{ $cash['on_hand'] < 0 ? 'text-danger' : '' }}">₱{{ number_format($cash['on_hand'], 2) }}</span></div>
                    </div>
                    <div class="text-muted small mt-3">
                        Only cash payments are counted. GCash, Maya and card are not in the drawer.
                        The cash on hand becomes the next day's opening balance.
                    </div>
                </div></div>
            </div>

            <div class="col-lg-7">
                <div class="card h-100"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-baseline mb-2">
                        <h5 class="mb-0">Remittances</h5>
                        <span class="text-muted small">{{ $remittances->count() }} in this range</span>
                    </div>
                    <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 dc">
                        <thead><tr><th>When</th><th>Recorded by</th><th>Note</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @forelse ($remittances as $r)
                                <tr>
                                    <td>{{ $r->remitted_at->format('M d, h:i A') }}</td>
                                    <td>{{ $r->user->name ?? '-' }}</td>
                                    <td class="note">{{ $r->note ?: '-' }}</td>
                                    <td class="text-end">₱{{ number_format($r->amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-muted">No remittances in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    </div>
                </div></div>
            </div>
        </div>

        <div class="card"><div class="card-body">
            <h5>Daily cash</h5>
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 dc">
                <thead><tr>
                    <th>Date</th>
                    <th class="text-end">Opening</th>
                    <th class="text-end">Cash sales</th>
                    <th class="text-end">Expenses</th>
                    <th class="text-end">Remitted</th>
                    <th class="text-end">Cash on hand</th>
                    <th class="text-end ps-4">Difference</th>
                    <th class="ps-4">Opened by</th>
                </tr></thead>
                <tbody>
                    @forelse ($cashDays as $d)
                        <tr>
                            <td>{{ $d['date']->format('M d, Y') }}</td>
                            <td class="text-end">₱{{ number_format($d['opening'], 2) }}</td>
                            <td class="text-end">₱{{ number_format($d['sales'], 2) }}</td>
                            <td class="text-end">₱{{ number_format($d['expenses'], 2) }}</td>
                            <td class="text-end">₱{{ number_format($d['remitted'], 2) }}</td>
                            <td class="text-end fw-semibold">₱{{ number_format($d['on_hand'], 2) }}</td>
                            <td class="text-end ps-4">
                                @if ($d['difference'] === null)
                                    <span class="text-muted">First day</span>
                                @elseif (abs($d['difference']) < 0.01)
                                    <span class="text-muted">Matched</span>
                                @else
                                    <span class="{{ $d['difference'] < 0 ? 'text-danger' : 'text-success' }} fw-semibold">{{ $d['difference'] > 0 ? '+' : '−' }}₱{{ number_format(abs($d['difference']), 2) }}</span>
                                    @if ($d['note'])<div class="small text-muted" style="white-space:normal">{{ $d['note'] }}</div>@endif
                                @endif
                            </td>
                            <td class="ps-4">{{ $d['user'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-muted">No opening balance was recorded in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
            <div class="text-muted small mt-2">
                Difference compares the counted opening balance with the expected one (the previous day's cash on hand).
                Matched means the drawer was exactly as expected.
            </div>
        </div></div>
    </div>

    {{-- PRODUCTS --}}
    <div class="tab-pane fade" id="products" role="tabpanel">
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Most bought items</h5>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Product</th><th class="text-end">Pieces</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($top as $t)
                                <tr><td>{{ $t->name }}</td><td class="text-end">{{ $t->units }}</td><td class="text-end">{{ number_format($t->revenue, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Most bought categories</h5>
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Category</th><th class="text-end">Pieces</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($topCategories as $c)
                                <tr><td>{{ $c->name }}</td><td class="text-end">{{ $c->units }}</td><td class="text-end">{{ number_format($c->revenue, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
        </div>
    </div>

    {{-- EXPENSES AND VOIDS --}}
    <div class="tab-pane fade" id="expenses" role="tabpanel">
        <div class="card mb-3"><div class="card-body">
            <div class="d-flex justify-content-between">
                <h5>Expenses</h5>
                <a href="{{ route('expenses.index', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="small">View or add</a>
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

        @include('reports._voids')
    </div>
</div>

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

    // Remember the open tab (also lets the dashboard link straight to #cash)
    window.addEventListener('DOMContentLoaded', () => {
        const KEY = 'reportsTab';
        let want = location.hash.replace('#', '');
        if (!want) { try { want = sessionStorage.getItem(KEY) || ''; } catch (e) {} }
        if (want) {
            const btn = document.querySelector('[data-bs-target="#' + want + '"]');
            if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
        }
        document.querySelectorAll('[data-bs-toggle="tab"]').forEach(b => {
            b.addEventListener('shown.bs.tab', e => {
                try { sessionStorage.setItem(KEY, e.target.dataset.bsTarget.slice(1)); } catch (err) {}
            });
        });
    });
</script>
@endsection