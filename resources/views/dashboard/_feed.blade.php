@php
    $badgeColors = [
        'sale'    => ['Sale', 'success'],
        'void'    => ['Void', 'danger'],
        'stock'   => ['Stock', 'primary'],
        'damaged' => ['Damaged', 'warning'],
        'expense' => ['Expense', 'secondary'],
        'remittance' => ['Remittance', 'secondary'],
    ];
@endphp

@forelse ($events as $e)
    <div class="d-flex align-items-start gap-3 border-top py-2">
        <span class="text-muted small flex-shrink-0 mt-1 view-width-60px" >{{ $e['time']->format('h:i A') }}</span>
        
        <!-- FIXED BADGE -->
        <span class="badge bg-{{ $badgeColors[$e['type']][1] ?? 'secondary' }} flex-shrink-0 mt-1 text-center view-min-width-85px" >
            {{ $badgeColors[$e['type']][0] ?? 'Update' }}
        </span>
        
        <span class="flex-grow-1 mt-1">
            <span class="d-block small">
                @if(!empty($e['who']))
                    <strong>{{ $e['who'] }}</strong> &middot; 
                @endif
                {{ $e['title'] }}
                @if ($e['type'] === 'remittance')
                    ₱{{ number_format($e['amount'], 2) }}
                @endif
            </span>
            @if ($e['detail'])
                <span class="d-block text-muted view-font-size-0-75rem" >{{ $e['detail'] }}</span>
            @endif
        </span>
    </div>
@empty
    <div class="text-center text-muted py-4">No recent activity.</div>
@endforelse
