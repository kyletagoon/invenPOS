@extends('layouts.bootstrap')
@section('title', 'Sales & Reports')

@section('content')
<link rel="stylesheet" href="{{ asset('css/frontend/reports-index.css') }}">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div><div class="sc-eyebrow">Performance</div><h2 class="mb-1">Sales &amp; reports</h2><p class="text-muted mb-0">Review sales, payments, and store performance.</p></div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('expenses.index') }}" class="btn btn-outline-dark">Expenses</a>
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#exportModal">Export Reports</button>
    </div>
</div>

<form method="GET" class="row g-2 align-items-end mb-3">
    <!-- Quick Select -->
    <div class="col-auto">
        <label for="field-reports-index-period-1" class="form-label small mb-1 text-muted">Quick Select</label>
        <select id="field-reports-index-period-1" name="period" class="form-select" data-change="report-period">
            
            <!-- Dynamically show Custom Date if active -->
            @if($period === 'custom')
                <option value="custom" selected>Custom Date</option>
            @endif
            
            <option value="today" @selected($period == 'today')>Today</option>
            <option value="7_days" @selected($period == '7_days')>Last 7 Days</option>
            <option value="this_month" @selected($period == 'this_month')>This Month</option>
            <option value="last_month" @selected($period == 'last_month')>Last Month</option>
            <option value="3_months" @selected($period == '3_months')>Last 3 Months</option>
            <option value="6_months" @selected($period == '6_months')>Last 6 Months</option>
            <option value="this_year" @selected($period == 'this_year')>This Year</option>
            <option value="all_time" @selected($period == 'all_time')>All Time</option>
        </select>
    </div>
    
    <!-- From Date -->
    <div class="col-auto">
        <label for="fromDate" class="form-label small mb-1 text-muted">From</label>
        <input type="date" name="from" id="fromDate" class="form-control" value="{{ $period === 'all_time' ? '' : $from->format('Y-m-d') }}">
    </div>
    
    <!-- To Date -->
    <div class="col-auto">
        <label for="toDate" class="form-label small mb-1 text-muted">To</label>
        <input type="date" name="to" id="toDate" class="form-control" value="{{ $period === 'all_time' ? '' : $to->format('Y-m-d') }}">
    </div>
    
    <!-- Apply Button -->
    <div class="col-auto">
        <button type="submit" class="btn btn-dark">Apply</button>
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
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epay" type="button" role="tab">E-payments</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#products" type="button" role="tab">Products</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#stock-corrections" type="button" role="tab">Stock corrections</button></li>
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
                        <strong>₱{{ number_format($summary['total'], 2) }} <small class="text-muted">in selected range</small></strong>
                    </div>
                    <canvas id="rangeChart" height="120"></canvas>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card h-100"><div class="card-body">
                    <h5>Profit breakdown</h5>
                    <div class="brk">
                        <div><span>Sales + exchange top-ups</span><span class="amt">₱{{ number_format($summary['total'], 2) }}</span></div>
                        @if($summary['vat'] > 0)
                        <div><span class="text-muted">Historical VAT</span><span class="amt text-muted">₱{{ number_format($summary['vat'], 2) }}</span></div>
                        @endif
                        <div><span class="text-muted">Exchange top-ups received</span><span class="amt">₱{{ number_format($summary['exchange_topups'], 2) }}</span></div>
                        <div><span class="text-muted">Discounts given</span><span class="amt text-muted">₱{{ number_format($summary['discounts'], 2) }}</span></div>
                        <div><span>Gross profit</span><span class="amt {{ $summary['gross_profit'] < 0 ? 'text-danger' : 'text-success' }}">₱{{ number_format($summary['gross_profit'], 2) }}</span></div>
                        <div><span>Expenses</span><span class="amt">− ₱{{ number_format($summary['expenses'], 2) }}</span></div>
                        <div class="total"><span>Net profit</span><span class="amt {{ $summary['net_profit'] < 0 ? 'text-danger' : 'text-success' }}">₱{{ number_format($summary['net_profit'], 2) }}</span></div>
                    </div>
                    <div class="text-muted small mt-2">{{ $summary['vat'] > 0 ? 'Gross profit = sales − historical VAT − cost of items.' : 'Gross profit = sales − cost of items.' }}</div>
                </div></div>
            </div>
        </div>

        <div class="sc-report-breakdowns">
            <div class="sc-report-breakdown">
                <div class="card h-100"><div class="card-body">
                    <h5>Sales by date</h5>
                    <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
                        <thead><tr><th>Date</th><th class="text-end">Sales</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($daily as $d)
                                <tr><td>{{ \Carbon\Carbon::parse($d->day)->format('M d, Y') }}</td><td class="text-end">{{ $d->transactions }}</td><td class="text-end">{{ number_format($d->total, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div></div>
            </div>
            <div class="sc-report-breakdown">
                <div class="card h-100"><div class="card-body">
                    <h5>Sales by staff</h5>
                    <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
                        <thead><tr><th>Staff</th><th class="text-end">Sales</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            @forelse ($staff as $s)
                                <tr><td>{{ $s->staff }}</td><td class="text-end">{{ $s->transactions }}</td><td class="text-end">{{ number_format($s->total, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div></div>
            </div>
            <div class="sc-report-breakdown">
                <div class="card h-100"><div class="card-body">
                    <h5>Payment totals</h5>
                    <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
                        <tbody>
                            @forelse ($payments as $p)
                                <tr><td>{{ ucfirst(str_replace('_', ' ', $p->method)) }}</td><td class="text-end">{{ number_format($p->total, 2) }}</td></tr>
                            @empty
                                <tr><td class="text-muted">No payments in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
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
                    <th>Reason / Remarks</th>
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
                                @endif
                            </td>
                            <td class="ps-4">{{ $d['user'] ?? '-' }}</td>
                            <td style="min-width: 10rem; overflow-wrap: anywhere;">{{ $d['note'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-muted">No opening balance was recorded in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div></div>
    </div>

    {{-- Stock count audit history --}}
    <div class="tab-pane fade" id="stock-corrections" role="tabpanel">
        <div class="card"><div class="card-body">
            <h5>Stock count correction history</h5>
            <div class="table-responsive"><table class="table align-middle">
                <thead><tr><th>Count date</th><th>Corrected at</th><th>Corrected by</th><th>Reason / Remarks</th></tr></thead>
                <tbody>
                    @forelse ($stockCorrections as $correction)
                        <tr><td>{{ $correction->count_date }}</td><td>{{ $correction->created_at }}</td><td>{{ $correction->user_name }}</td><td style="overflow-wrap: anywhere; white-space: pre-wrap;">{{ filled($correction->reason) ? $correction->reason : '—' }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">No corrections in this range.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </div></div>
    </div>

    {{-- E-PAYMENTS --}}
    <div class="tab-pane fade" id="epay" role="tabpanel">
        @include('reports._epayments')
    </div>

    {{-- PRODUCTS --}}
    <div class="tab-pane fade" id="products" role="tabpanel">
        <p class="small text-muted">Product figures show original sales. Exchange replacements and top-up payments are listed in Exchanges.</p>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Most bought items</h5>
                    <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
                        <thead><tr><th>Product</th><th class="text-end">Pieces</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($top as $t)
                                <tr><td>{{ $t->name }}</td><td class="text-end">{{ $t->units }}</td><td class="text-end">{{ number_format($t->revenue, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div></div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100"><div class="card-body">
                    <h5>Most bought categories</h5>
                    <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
                        <thead><tr><th>Category</th><th class="text-end">Pieces</th><th class="text-end">Revenue</th></tr></thead>
                        <tbody>
                            @forelse ($topCategories as $c)
                                <tr><td>{{ $c->name }}</td><td class="text-end">{{ $c->units }}</td><td class="text-end">{{ number_format($c->revenue, 2) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted">No sales in this range.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                </div></div>
            </div>
        </div>
    </div>

    {{-- EXPENSES AND VOIDS --}}
    <div class="tab-pane fade" id="expenses" role="tabpanel">
        <div class="card mb-3"><div class="card-body">
            <div class="d-flex justify-content-between">
                <h5>Expenses</h5>
                <a href="{{ route('expenses.index', ['period' => $period, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="small">View or add</a>
            </div>
            <div class="table-responsive sc-summary-table"><table class="table table-sm mb-0">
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
            </table></div>
        </div></div>

        @include('reports._voids')
    </div>
</div>

@include('reports._exchanges')

@error('actual_stock')
    <div class="alert alert-danger">{{ $message }}</div>
@enderror
@error('actual_stock.*')
    <div class="alert alert-danger">Enter a whole number of zero or more for every product.</div>
@enderror
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $countStock ? 'modal-lg' : '' }}">
        <form method="POST" action="{{ route('reports.daily-sheet.counted') }}" class="modal-content border-0 shadow" id="exportForm" data-unsaved-no-navigation>
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="from" value="{{ $from->format('Y-m-d') }}">
            <input type="hidden" name="to" value="{{ $to->format('Y-m-d') }}">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0" id="exportCountTitle">{{ $countStock ? 'Count actual stock' : 'Count the cash on hand' }}</h5>
                    <div class="small text-muted">For {{ $cash['date']->format('M d, Y') }} (last day of the report)</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            @if ($countStock)
                <div class="modal-body" id="exportStockStep">
                    @if ($savedCount)
                        <input type="hidden" name="revision" value="{{ $savedCount->revision }}">
                        <label class="form-label" for="correctionReason">Correction reason (optional)</label>
                        <textarea class="form-control mb-3" id="correctionReason" name="correction_reason" maxlength="255" rows="2">{{ old('correction_reason') }}</textarea>
                    @endif
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Product</th><th scope="col">Total Stock</th><th scope="col">Actual Stock</th></tr></thead>
                            <tbody>
                                @forelse ($stockProducts as $product)
                                    <tr>
                                        <th scope="row">{{ $product->p_name }}</th>
                                        <td>{{ $product->ending_stock }}</td>
                                        <td>
                                            <input type="number" class="form-control" name="actual_stock[{{ $product->id }}]"
                                                   aria-label="Actual stock for {{ $product->p_name }}" min="0" max="2147483647"
                                                   step="1" inputmode="numeric" required>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3">No products to count.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0" id="exportStockActions">
                    <a class="small me-auto" data-export-without-counting href="{{ route('reports.daily-sheet', ['skip_cash' => 1, 'period' => $period, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Export without counting</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="exportStockContinue">Continue</button>
                </div>
            @endif
            <div class="modal-body {{ $countStock ? 'd-none' : '' }}" id="exportCashStep">
                <div class="border rounded p-3 mb-3 bg-light">
                    <div class="d-flex justify-content-between">
                        <span>Opening balance</span><span>₱{{ number_format($cash['opening'], 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between text-success">
                        <span>Cash sales</span><span>+ ₱{{ number_format($cash['sales'], 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between text-danger">
                        <span>Expenses</span><span>− ₱{{ number_format($cash['expenses'], 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between text-danger">
                        <span>Remitted</span><span>− ₱{{ number_format($cash['remitted'], 2) }}</span>
                    </div>
                    <div class="d-flex justify-content-between fw-bold border-top mt-2 pt-2">
                        <span>Should be in the drawer</span><span>₱{{ number_format($cash['on_hand'], 2) }}</span>
                    </div>
                </div>

                <label for="exCounted" class="form-label fw-semibold small text-uppercase mb-1">Cash counted in the drawer</label>
                <div class="input-group input-group-lg">
                    <span class="input-group-text">₱</span>
                    <input type="number" name="counted" id="exCounted" value="{{ $savedCount?->counted_cash }}" min="0" max="99999999" step="0.01" class="form-control text-center" placeholder="0.00" required @if ($countStock) disabled @endif>
                </div>
                <div id="exResult" class="mt-3 text-center view-min-height-3rem" ></div>
            </div>
            <div class="alert alert-danger mx-3 mb-2 d-none" id="exportError" role="alert"></div>
            <div class="modal-footer border-0 pt-0 {{ $countStock ? 'd-none' : '' }}" id="exportCashActions">
                @if ($countStock)
                    <button type="button" class="btn btn-link btn-sm me-auto" data-skip-cash>Export without counting cash</button>
                    <button type="button" class="btn btn-outline-secondary" id="exportStockBack">Back</button>
                @else
                    <a class="small me-auto" data-export-without-counting href="{{ route('reports.daily-sheet', ['period' => $period, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Export without counting</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                @endif
                <button type="submit" class="btn btn-success px-4">Export</button>
            </div>
        </form>
    </div>
</div>
<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div class="toast text-bg-success border-0" id="exportSuccess" role="status" aria-live="polite" aria-atomic="true">
        <div class="toast-body">Report exported successfully.</div>
    </div>
</div>
@php
$frontend_reports = [
    'expectedDrawer' => $cash['on_hand']
];
@endphp
<script type="application/json">@json($frontend_reports)</script>
<script src="{{ asset('js/frontend/reports.js') }}"></script>

<script src="{{ asset('vendor/chartjs/4.4.3/chart.umd.js') }}"></script>
@php
$frontend_reports_chart = [
    'labels' => $daily->sortBy('day')->pluck('day'),
    'totals' => $daily->sortBy('day')->pluck('total')
];
@endphp
<script src="{{ asset('js/frontend/chart-theme.js') }}"></script>
<script type="application/json">@json($frontend_reports_chart)</script>
<script src="{{ asset('js/frontend/reports-chart.js') }}"></script>
@endsection
