@extends('layouts.bootstrap')
@section('title', 'Dashboard')

@section('content')
<h2 class="mb-3">Dashboard</h2>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Today's sales</div>
        <div class="fs-3 fw-bold">PHP {{ number_format($today['total'], 2) }}</div>
        <div class="text-muted small">{{ $today['transactions'] }} completed sales</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Transactions today</div>
        <div class="fs-3 fw-bold">{{ $today['transactions'] }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Items in stock</div>
        <div class="fs-3 fw-bold">{{ number_format($stockUnits) }}</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
        <div class="text-muted small">Low stock</div>
        <div class="fs-3 fw-bold">{{ $lowStockTotal }}</div>
        <div class="text-muted small">Needs replenishment</div>
    </div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between">
                <h5>Sales overview</h5>
                <strong>PHP {{ number_format($week['sum'], 2) }} <small class="text-muted">last 7 days</small></strong>
            </div>
            <canvas id="weekChart" height="110"></canvas>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card"><div class="card-body">
            <div class="d-flex justify-content-between">
                <h5>Low-stock products</h5>
                <a href="{{ route('low-stock.index') }}">View all</a>
            </div>
            @forelse ($lowStock as $p)
                <div class="d-flex justify-content-between border-top py-2">
                    <div>{{ $p->p_name }}<div class="text-muted small">{{ $p->sku }}</div></div>
                    <span class="badge bg-warning text-dark align-self-center">{{ $p->p_quantity }} left</span>
                </div>
            @empty
                <p class="text-muted mb-0">Nothing is low on stock.</p>
            @endforelse
        </div></div>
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
</script>
@endsection