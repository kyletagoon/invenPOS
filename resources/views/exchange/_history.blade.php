<div class="table-responsive sc-exchange-history-table"><table class="table align-middle mb-0"><thead><tr><th>When</th><th>Receipt</th><th>By</th><th>Reason</th><th>Top-up</th><th>Actions</th></tr></thead><tbody>
@forelse($recent as $exchange)
<tr><td>{{ $exchange->created_at->format('M d, h:i A') }}</td><td>{{ $exchange->sale->receipt_no }}</td><td>{{ $exchange->user->name ?? '-' }}</td><td>{{ $exchange->reason ?: '—' }}</td><td>₱{{ number_format($exchange->top_up_amount, 2) }}</td><td><button type="button" class="btn btn-sm btn-outline-secondary" data-action="print-silently" data-url="{{ route('exchange.memo', $exchange) }}">Print memo</button></td></tr>
@empty<tr><td colspan="6" class="text-center text-muted py-5"><span class="sc-exchange-empty-message">No exchanges yet. Find a receipt above to start your first exchange.</span></td></tr>@endforelse
</tbody></table></div>
