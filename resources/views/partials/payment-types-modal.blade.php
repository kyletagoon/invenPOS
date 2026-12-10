@php
    $paymentTypes = \Illuminate\Support\Facades\DB::table('payment_types')->orderBy('name')->get();
    $currentPaymentTypes = $paymentTypes->whereNull('archived_at');
    $archivedPaymentTypes = $paymentTypes->whereNotNull('archived_at');
    $paymentArchiveTab = session('payment_types_tab') === 'archive' && ! $errors->has('payment_type');
@endphp
<div class="modal fade" id="addPaymentType" tabindex="-1" aria-labelledby="addPaymentTypeTitle" data-reopen="{{ ($errors->has('payment_type') || session('payment_types_tab')) ? 'true' : 'false' }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="addPaymentTypeTitle">Manage payment types</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if (session('payment_type_error'))
                    <div class="alert alert-danger">{{ session('payment_type_error') }}</div>
                @endif
                @if (session('payment_type_status'))
                    <div class="alert alert-success">{{ session('payment_type_status') }}</div>
                @endif
                <ul class="nav nav-tabs mb-3" role="tablist" aria-label="Payment type status">
                    <li class="nav-item" role="presentation"><button type="button" id="currentPaymentsTab" class="nav-link {{ ! $paymentArchiveTab ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#currentPaymentTypes" role="tab" aria-controls="currentPaymentTypes" aria-selected="{{ $paymentArchiveTab ? 'false' : 'true' }}">Active payment types ({{ $currentPaymentTypes->count() }})</button></li>
                    <li class="nav-item" role="presentation"><button type="button" id="archivedPaymentsTab" class="nav-link {{ $paymentArchiveTab ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#archivedPaymentTypes" role="tab" aria-controls="archivedPaymentTypes" aria-selected="{{ $paymentArchiveTab ? 'true' : 'false' }}">Archived payment types ({{ $archivedPaymentTypes->count() }})</button></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane {{ ! $paymentArchiveTab ? 'show active' : '' }}" id="currentPaymentTypes" role="tabpanel" aria-labelledby="currentPaymentsTab">
                        @forelse ($currentPaymentTypes as $type)
                            <form method="POST" action="{{ route('payment-types.archive', $type->name_key) }}" class="d-flex justify-content-between align-items-center mb-2" data-review="static" data-review-title="Archive payment type?" data-review-message="Archive {{ $type->name }}? It will not be available for new payments. Existing transactions will remain unchanged." data-review-ok="Archive">
                                @csrf @method('PATCH')
                                <span>{{ $type->name }}</span>
                                <button class="btn btn-sm btn-outline-danger" aria-label="Archive {{ $type->name }}" @disabled($currentPaymentTypes->count() <= 1)>Archive</button>
                            </form>
                        @empty
                            <p class="text-muted small">No current payment types.</p>
                        @endforelse
                        @if ($currentPaymentTypes->count() === 1)
                            <p class="text-muted small">Keep at least one payment type available.</p>
                        @endif
                        <form method="POST" action="{{ route('payment-types.store') }}" class="mt-3">
                            @csrf
                            <label for="paymentTypeName" class="form-label">New payment type</label>
                            <input id="paymentTypeName" name="payment_type" class="form-control mb-2" required maxlength="40" value="{{ old('payment_type') }}">
                            @error('payment_type')<div class="text-danger mb-2">{{ $message }}</div>@enderror
                            <div class="text-end"><button class="btn btn-dark">Confirm</button></div>
                        </form>
                    </div>
                    <div class="tab-pane {{ $paymentArchiveTab ? 'show active' : '' }}" id="archivedPaymentTypes" role="tabpanel" aria-labelledby="archivedPaymentsTab">
                        <p class="small text-muted">Archived payment types cannot be used for new payments. Past transactions remain unchanged.</p>
                        @forelse ($archivedPaymentTypes as $type)
                            <form method="POST" action="{{ route('payment-types.restore', $type->name_key) }}" class="d-flex justify-content-between align-items-center mb-2" data-review="static" data-review-title="Restore payment type?" data-review-message="Restore {{ $type->name }}? It will be available for new payments again." data-review-ok="Restore" data-review-class="btn-success">
                                @csrf @method('PATCH')
                                <span>{{ $type->name }}</span>
                                <button class="btn btn-sm btn-outline-success" aria-label="Restore {{ $type->name }}">Restore</button>
                            </form>
                        @empty
                            <p class="text-muted small">No archived payment types.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="{{ asset('js/frontend/payment-types.js') }}" defer></script>
