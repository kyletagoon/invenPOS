@php $idleMinutes = max(1, (int) config('session.lifetime', 10)); @endphp

<form id="idleLogoutForm" method="POST" action="{{ route('logout') }}" class="d-none">@csrf<input type="hidden" name="session_expired" value="1"></form>

<div class="modal fade view-z-index-2000" id="idleModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true" >
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
            <div class="modal-body text-center pt-4">
                <h5 class="mb-2">Still there?</h5>
                <div>You will be logged out in <strong id="idleLeft">60</strong> seconds.</div>
                <div class="small text-muted mt-2">Anything not saved, like a sale in progress, will be lost.</div>
            </div>
            <div class="modal-footer justify-content-center border-0 pt-0 pb-4">
                <button type="button" class="btn btn-outline-secondary px-3" id="idleOut">Log out now</button>
                <button type="button" class="btn btn-dark px-3" id="idleStay">Stay logged in</button>
            </div>
        </div>
    </div>
</div>

@php
$frontend_idle_logout = [
    'idleMinutes' => $idleMinutes
];
@endphp
<script type="application/json">@json($frontend_idle_logout)</script>
<script src="{{ asset('js/frontend/idle-logout.js') }}"></script>