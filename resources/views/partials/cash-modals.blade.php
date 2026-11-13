@php
    $cashSvc  = app(\App\Services\CashService::class);

    // Once today's opening balance exists it cannot change, so remember that for the rest of the day.
    $openKey      = 'cash_opened_' . today()->toDateString();
    $needsOpening = ! \Illuminate\Support\Facades\Cache::get($openKey);
    if ($needsOpening && $cashSvc->opening(today())) {
        \Illuminate\Support\Facades\Cache::put($openKey, true, now()->endOfDay());
        $needsOpening = false;
    }

    $expectedOpen = $needsOpening ? $cashSvc->expectedOpening(today()) : null;
    $openErr      = $errors->getBag('opening');
    $remitErr     = $errors->getBag('remit');
@endphp

@if ($needsOpening)
<div class="modal fade" id="openingModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form data-unsaved="opening cash count" method="POST" action="{{ route('cash.open') }}" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0">Opening balance</h5>
                    <div class="small text-muted">{{ now()->format('l, F j, Y') }}</div>
                </div>
            </div>
            <div class="modal-body">
                @if ($expectedOpen !== null)
                    <div class="rounded p-3 mb-3" style="background:#f4f1ea">
                        <div class="small text-muted">Expected cash in the drawer (yesterday's cash on hand)</div>
                        <div class="fs-4 fw-bold">₱{{ number_format($expectedOpen, 2) }}</div>
                    </div>
                    <p class="text-muted small">Count the drawer. If it matches, press Confirm. If it is different, type the real amount and a short note.</p>
                @else
                    <p class="text-muted">This is the first opening balance. Count the cash in the drawer and type it below. After this it carries over automatically.</p>
                @endif

                <label class="form-label fw-semibold">Cash in the drawer now</label>
                <div class="input-group input-group-lg mb-1">
                    <span class="input-group-text">₱</span>
                    <input type="number" step="0.01" min="0" name="opening_amount" id="openingAmount"
                           class="form-control @if ($openErr->has('opening_amount')) is-invalid @endif"
                           value="{{ old('opening_amount', $expectedOpen !== null ? number_format($expectedOpen, 2, '.', '') : '') }}" required>
                </div>
                @if ($openErr->has('opening_amount'))<div class="text-danger small">{{ $openErr->first('opening_amount') }}</div>@endif

                <label class="form-label mt-3 mb-1">Note <span class="text-muted small">(needed only if the amount is different)</span></label>
                <input type="text" name="note" maxlength="255" class="form-control @if ($openErr->has('note')) is-invalid @endif"
                       value="{{ old('note') }}" placeholder="Example: counted ₱50 short">
                @if ($openErr->has('note'))<div class="text-danger small">{{ $openErr->first('note') }}</div>@endif
            </div>
            <div class="modal-footer border-0 pt-0 d-flex justify-content-between">
                <button type="submit" form="cashLogoutForm" class="btn btn-link text-muted">Log out</button>
                <button type="submit" class="btn btn-dark px-4">Confirm</button>
            </div>
        </form>
    </div>
</div>
<form method="POST" action="{{ route('logout') }}" id="cashLogoutForm" class="d-none">@csrf</form>
@endif

<div class="modal fade" id="remitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form data-unsaved="cash remittance" method="POST" action="{{ route('cash.remit') }}" class="modal-content border-0 shadow">
            @csrf
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-0">Remit cash</h5>
                    <div class="small text-muted">Cash handed over to the owner or bank</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-semibold">Amount</label>
                <div class="input-group input-group-lg mb-1">
                    <span class="input-group-text">₱</span>
                    <input type="number" step="0.01" min="0.01" name="amount" id="remitAmount"
                           class="form-control @if ($remitErr->has('amount')) is-invalid @endif" value="{{ old('amount') }}" required>
                </div>
                @if ($remitErr->has('amount'))<div class="text-danger small">{{ $remitErr->first('amount') }}</div>@endif

                <label class="form-label mt-3 mb-1">Note <span class="text-muted small">(optional)</span></label>
                <input type="text" name="note" maxlength="255" class="form-control" value="{{ old('note') }}" placeholder="Example: end of day drop">
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark px-4">Record remittance</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const opening = document.getElementById('openingModal');
    if (opening) {
        opening.addEventListener('shown.bs.modal', () => {
            const i = document.getElementById('openingAmount');
            i.focus(); i.select();
        });
        new bootstrap.Modal(opening, { backdrop: 'static', keyboard: false }).show();
    }

    const remit = document.getElementById('remitModal');
    remit.addEventListener('shown.bs.modal', () => document.getElementById('remitAmount').focus());
    @if ($remitErr->any() && ! $needsOpening)
        new bootstrap.Modal(remit).show();
    @endif
})();
</script>