<div class="modal fade" id="addPaymentType" tabindex="-1" aria-labelledby="addPaymentTypeTitle">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="addPaymentTypeTitle">Add payment</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @foreach (\Illuminate\Support\Facades\DB::table('payment_types')->orderBy('name')->get() as $type)
                    <form method="POST" action="{{ route('payment-types.destroy', $type->name_key) }}" class="d-flex justify-content-between align-items-center mb-2">
                        @csrf
                        @method('DELETE')
                        <span>{{ $type->name }}</span>
                        <button class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $type->name }}">Remove</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('payment-types.store') }}" class="mt-3">
                    @csrf
                    <label for="paymentTypeName" class="form-label">New payment type</label>
                    <input id="paymentTypeName" name="payment_type" class="form-control mb-2" required maxlength="40" value="{{ old('payment_type') }}">
                    @error('payment_type')<div class="text-danger mb-2">{{ $message }}</div>@enderror
                    <div class="text-end"><button class="btn btn-dark">Confirm</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
@error('payment_type')
    <script>
        window.addEventListener('load', () => {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addPaymentType')).show();
        });
    </script>
@enderror
