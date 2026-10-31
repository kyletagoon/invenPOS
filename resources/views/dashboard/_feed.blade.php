@php
    $badge = [
        'sale' => ['Sale', 'success'], 'void' => ['Void', 'danger'], 'stock' => ['Stock', 'primary'],
        'damaged' => ['Damaged', 'warning'], 'expense' => ['Expense', 'secondary'],
    ];
@endphp
<ul class="list-group list-group-flush">
    @forelse ($events as $e)
        <li class="list-group-item d-flex gap-2 align-items-start px-0">
            <span class="text-muted small flex-shrink-0" style="width:62px">{{ $e['time']->format('h:i A') }}</span>
            <span class="badge bg-{{ $badge[$e['type']][1] }} flex-shrink-0" style="width:64px">{{ $badge[$e['type']][0] }}</span>
            <span class="flex-grow-1 small">
                @if (! empty($e['who']))<strong>{{ $e['who'] }}</strong> &middot; @endif{{ $e['title'] }}
                @if ($e['detail'])<span class="d-block text-muted">{{ $e['detail'] }}</span>@endif
            </span>
            @if ($e['amount'] !== null)
                <span class="small fw-semibold">₱{{ number_format($e['amount'], 2) }}</span>
            @endif
        </li>
    @empty
        <li class="list-group-item text-muted px-0">Nothing yet today.</li>
    @endforelse
</ul>