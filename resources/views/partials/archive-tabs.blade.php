<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Record status">
    <a class="btn {{ ! $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route($archiveRoute, ['tab' => 'current']) }}" @if (! $archived) aria-current="page" @endif>Current</a>
    <a class="btn {{ $archived ? 'btn-dark' : 'btn-outline-secondary' }}" href="{{ route($archiveRoute, ['tab' => 'archive']) }}" @if ($archived) aria-current="page" @endif>Archive</a>
</nav>
@if ($archived)
    <p class="small text-muted">Archived records are preserved and unavailable for new operations. Restore a record to use it again.</p>
@endif
