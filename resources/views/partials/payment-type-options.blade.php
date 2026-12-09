<datalist id="savedPaymentTypes">
    @foreach (\App\Support\PaymentTypes::current()->filter(fn ($type) => \App\Support\PaymentTypes::method($type->name_key) === 'other') as $type)
        <option value="{{ $type->name }}"></option>
    @endforeach
</datalist>
