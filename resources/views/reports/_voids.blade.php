@php
    // Only whole-sale voids are listed. Items removed from the cart are no longer recorded.
    $voidedSales = $voids->filter(fn ($v) => str_starts_with((string) $v->p_name, 'Sale '));
@endphp
<div class="card mt-3">
    <div class="card-body">
        <h5>Voided sales</h5>
        <table class="table table-sm mb-0">
            <thead>
                <tr><th>Receipt</th><th>Voided by</th><th>Time</th><th>Reason</th><th class="text-end">Amount</th></tr>
            </thead>
            <tbody>
                @forelse ($voidedSales as $v)
                    <tr>
                        <td>{{ \Illuminate\Support\Str::after($v->p_name, 'Sale ') }}</td>
                        <td>{{ $v->user->name ?? '-' }}</td>
                        <td>{{ $v->created_at->format('M d, h:i A') }}</td>
                        <td>{{ $v->reason ?? '-' }}</td>
                        <td class="text-end">{{ number_format($v->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No voided sales in this range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>