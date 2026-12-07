<datalist id="savedPaymentTypes">
    @foreach (\Illuminate\Support\Facades\DB::table('payment_types')->orderBy('name')->pluck('name') as $name)
        <option value="{{ $name }}"></option>
    @endforeach
</datalist>
