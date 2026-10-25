<div class="card mt-3">
    <div class="card-body">
        <h5>Voided items</h5>
        <table class="table table-sm mb-0">
            <thead>
                <tr><th>Item</th><th>Staff</th><th>Time</th><th>Reason</th><th class="text-end">Amount</th></tr>
            </thead>
            <tbody>
                @forelse ($voids as $v)
                    <tr>
                        <td>{{ $v->p_name }} x {{ $v->quantity }}</td>
                        <td>{{ $v->user->name ?? '-' }}</td>
                        <td>{{ $v->created_at->format('M d, h:i A') }}</td>
                        <td>{{ $v->reason ?? '-' }}</td>
                        <td class="text-end">{{ number_format($v->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No voided items in this range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>