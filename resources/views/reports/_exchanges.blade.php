<div class="card mt-4"><div class="card-body">
<h5>Exchanges</h5>
<p class="small text-muted">Exchanges retain the original receipt. Only top-ups are additional money received; replacement basket values are not counted again as a full sale.</p>
<div class="table-responsive"><table class="table table-sm">
<thead><tr><th>When</th><th>Original receipt</th><th>Staff</th><th>Returned</th><th>Replacements</th><th>Reason</th><th>Return credit</th><th>Replacement value</th><th>Top-up</th><th>Payment</th></tr></thead>
<tbody>@forelse($exchanges as $exchange)
<tr><td>{{ $exchange['time'] }}</td><td><a href="{{ route('exchange.memo', $exchange['id']) }}" target="_blank">{{ $exchange['receipt'] }}</a></td><td>{{ $exchange['staff'] }}</td><td>{{ $exchange['returned'] }}</td><td>{{ $exchange['given'] }}</td><td>{{ $exchange['reason'] }}</td><td>{{ $exchange['credit'] === null ? 'Not recorded' : '₱'.number_format($exchange['credit'], 2) }}</td><td>{{ $exchange['replacement_total'] === null ? 'Not recorded' : '₱'.number_format($exchange['replacement_total'], 2) }}</td><td>₱{{ number_format($exchange['topup'], 2) }}</td><td>{{ $exchange['payments'] ?: 'No payment' }}</td></tr>
@empty<tr><td colspan="10">No exchanges in this period.</td></tr>@endforelse</tbody>
</table></div></div></div>
