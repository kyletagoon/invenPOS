<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Record status">
    <a class="btn {{ ! $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route($archiveRoute, array_merge(request()->except(['tab', 'page']), ['tab' => 'current'])) }}" @if (! $archived) aria-current="page" @endif>Current</a>
    <a class="btn {{ $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route($archiveRoute, array_merge(request()->except(['tab', 'page']), ['tab' => 'archive'])) }}" @if ($archived) aria-current="page" @endif>Archived records</a>
</nav>
@if ($archived)
    <p class="small text-muted">Archived records are kept for history and hidden from new operations. Restoring returns the record to the Current list; it does not recreate past transactions or change stock.</p>
    @if(in_array($archiveRoute, ['discounts.index', 'events.index'], true))
        <p class="small text-muted">Restored {{ $archiveRoute === 'discounts.index' ? 'discounts' : 'events' }} remain inactive. Review and activate them separately before use.</p>
    @endif
@endif
