@extends('layouts.bootstrap')
@section('title', 'Dashboard')

@section('content')
<style>
    a.stat { display: block; text-decoration: none; color: inherit; }
    a.stat .card { border-left: 4px solid var(--c, #B5483F); transition: box-shadow .15s, transform .15s; }
    a.stat:hover .card { box-shadow: 0 4px 14px rgba(0,0,0,.12); transform: translateY(-2px); }
    .stat .ico { width: 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
                 font-weight: 700; color: #fff; background: var(--c, #B5483F); }
    a.lowrow { text-decoration: none; color: inherit; }
    a.lowrow:hover { background: #f4f1ea; }
</style>

{{-- Header --}}
<div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-4">
    <div>
        <div class="text-muted">{{ now()->format('l, F j, Y') }}</div>
        <h2 class="mb-0">{{ $greeting }}, {{ explode(' ', auth()->user()->name)[0] }}</h2>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('pos.index') }}" class="btn btn-danger">New sale</a>
        <a href="{{ route('exchange.index') }}" class="btn btn-outline-dark">Exchange</a>
        <a href="{{ route('products.create') }}" class="btn btn-outline-dark">Add product</a>
        <button type="button" id="dashScan" class="btn btn-dark">Scan item</button>
    </div>
</div>

{{-- Number cards (all clickable) --}}
<div class="row g-3 mb-4">
@if ($isAdmin)
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('receipts.index') }}" style="--c:#B5483F"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Today's sales</span><span class="ico">₱</span></div>
        <div class="fs-4 fw-bold">₱{{ number_format($today['total'], 2) }}</div>
        <div class="text-muted small">{{ $today['transactions'] }} completed sales</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('receipts.index') }}" style="--c:#2f6fb3"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Transactions</span><span class="ico">#</span></div>
        <div class="fs-4 fw-bold">{{ $today['transactions'] }}</div>
        <div class="text-muted small">today</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('products.index') }}" style="--c:#198754"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Items in stock</span><span class="ico">▤</span></div>
        <div class="fs-4 fw-bold">{{ number_format($stockUnits) }}</div>
        <div class="text-muted small">pieces</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('low-stock.index') }}" style="--c:#f0ad00"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Low stock</span><span class="ico">!</span></div>
        <div class="fs-4 fw-bold">{{ $lowStockTotal }}</div>
        <div class="text-muted small">needs replenishment</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('stock-requests.index') }}" style="--c:#6f42c1"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Pending approvals</span><span class="ico">✓</span></div>
        <div class="fs-4 fw-bold">{{ $pendingApprovals }}</div>
        <div class="text-muted small">stock requests</div>
    </div></div></a></div>
    <div class="col-6 col-md-4 col-xl-2"><a class="stat" href="{{ route('expenses.index') }}" style="--c:#6c757d"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Expenses today</span><span class="ico">−</span></div>
        <div class="fs-4 fw-bold">₱{{ number_format($expensesToday, 2) }}</div>
        <div class="text-muted small">recorded</div>
    </div></div></a></div>
@else
    <div class="col-6 col-lg-3"><a class="stat" href="{{ route('receipts.index') }}" style="--c:#B5483F"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">My sales today</span><span class="ico">₱</span></div>
        <div class="fs-4 fw-bold">₱{{ number_format($mine['sales_total'], 2) }}</div>
        <div class="text-muted small">{{ $mine['sales_count'] }} sales</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat" href="{{ route('activity.index') }}" style="--c:#2f6fb3"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Pieces sold</span><span class="ico">#</span></div>
        <div class="fs-4 fw-bold">{{ $mine['pieces_sold'] }}</div>
        <div class="text-muted small">today</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat" href="{{ route('stock-requests.index') }}" style="--c:#6f42c1"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">My pending requests</span><span class="ico">…</span></div>
        <div class="fs-4 fw-bold">{{ $myPending }}</div>
        <div class="text-muted small">waiting for an admin</div>
    </div></div></a></div>
    <div class="col-6 col-lg-3"><a class="stat" href="{{ route('low-stock.index') }}" style="--c:#f0ad00"><div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-1"><span class="text-muted small">Low stock</span><span class="ico">!</span></div>
        <div class="fs-4 fw-bold">{{ $lowStockTotal }}</div>
        <div class="text-muted small">needs replenishment</div>
    </div></div></a></div>
@endif
</div>

{{-- Low stock panel (shared) --}}
@php ob_start(); @endphp
<div class="card h-100"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0">Low-stock products</h5>
        <a href="{{ route('low-stock.index') }}">View all</a>
    </div>
    @forelse ($lowStock as $p)
        <a href="{{ route('products.edit', $p) }}" class="lowrow d-flex justify-content-between border-top py-2 px-1">
            <div>{{ $p->p_name }}<div class="text-muted small">{{ $p->sku }}</div></div>
            <span class="badge bg-warning text-dark align-self-center">{{ $p->p_quantity }} left</span>
        </a>
    @empty
        <p class="text-muted mb-0">Nothing is low on stock.</p>
    @endforelse
</div></div>
@php $lowPanel = ob_get_clean(); @endphp

@if ($isAdmin)
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex justify-content-between flex-wrap">
                    <h5>Sales overview</h5>
                    <strong>₱{{ number_format($week['sum'], 2) }} <small class="text-muted">last 7 days</small></strong>
                </div>
                <canvas id="weekChart" height="110"></canvas>
            </div></div>
        </div>
        <div class="col-lg-4">{!! $lowPanel !!}</div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">Team today</h5>
                    <a href="{{ route('activity.index') }}">Full activity</a>
                </div>
                <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Name</th><th class="text-end">Sales</th><th class="text-end">Total</th><th class="text-end">Stock req.</th><th class="text-end">Voids</th></tr></thead>
                    <tbody>
                    @foreach ($team as $row)
                        <tr style="cursor:pointer" onclick="window.location='{{ route('activity.index', ['user_id' => $row['user']->id]) }}'">
                            <td><a href="{{ route('activity.index', ['user_id' => $row['user']->id]) }}" class="text-decoration-none">{{ $row['user']->name }}</a></td>
                            <td class="text-end">{{ $row['s']['sales_count'] }}</td>
                            <td class="text-end">₱{{ number_format($row['s']['sales_total'], 2) }}</td>
                            <td class="text-end">{{ $row['s']['stock_requests'] }}</td>
                            <td class="text-end">{{ $row['s']['voids'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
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
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Recent receipts</h5>
            <a href="{{ route('receipts.index') }}">All receipts</a>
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
                    <td class="text-end"><a href="{{ route('pos.receipt', ['sale' => $s, 'copy' => 1]) }}" target="_blank">View</a></td>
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
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">My activity today</h5>
                    <a href="{{ route('activity.index') }}">See week and month</a>
                </div>
                @include('dashboard._feed', ['events' => $myFeed])
            </div></div>
        </div>
        <div class="col-lg-4">{!! $lowPanel !!}</div>
    </div>
@endif

<script>
    document.getElementById('dashScan').addEventListener('click', () => {
        InvenScan.open('Scan an item QR code', code => {
            window.location = @json(route('products.index')) + '?q=' + encodeURIComponent(code);
        });
    });
</script>

@if ($isAdmin)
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
@endif
@endsection