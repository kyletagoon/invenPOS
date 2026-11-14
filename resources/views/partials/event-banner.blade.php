@php
    $runningEvents = app(\App\Services\PricingService::class)->running(withRelations: false);

    $describe = function ($e) {
        $what = $e->price_type === 'fixed_price'
            ? 'Price ₱' . number_format((float) $e->value, 2)
            : rtrim(rtrim(number_format((float) $e->value, 2), '0'), '.') . '% off';

        $where = match ($e->scope) {
            'categories' => 'on selected categories',
            'selected'   => 'on selected items',
            default      => 'on all items',
        };

        $until = $e->ends_on ? ' · until ' . \Carbon\Carbon::parse($e->ends_on)->format('M j') : '';

        return $what . ' ' . $where . $until;
    };
@endphp

@if (count($runningEvents))
    <div class="mb-3">
        @foreach ($runningEvents as $e)
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-2" role="alert">
                <span class="badge bg-danger">EVENT</span>
                <div><strong>{{ $e->name }}</strong> <span class="ms-1">{{ $describe($e) }}</span></div>
            </div>
        @endforeach
    </div>
@endif
