<div class="card mt-4"><div class="card-body">
<h5>Exchanges</h5>
<p class="small text-muted">One-for-one exchanges are recorded separately from sales. No additional payment or refund.</p>
<div class="table-responsive"><table class="table table-sm">
<thead><tr><th>When</th><th>Original receipt</th><th>Staff</th><th>Returned</th><th>Replacements</th><th>Reason</th></tr></thead>
<tbody>@forelse($exchanges as $exchange)
<tr><td>{{ $exchange['time'] }}</td><td><a href="{{ route('exchange.memo', $exchange['id']) }}" target="_blank">{{ $exchange['receipt'] }}</a></td><td>{{ $exchange['staff'] }}</td><td>{{ $exchange['returned'] }}</td><td>{{ $exchange['given'] }}</td><td>{{ $exchange['reason'] }}</td></tr>
@empty<tr><td colspan="6">No exchanges in this period.</td></tr>@endforelse</tbody>
</table></div></div></div>
