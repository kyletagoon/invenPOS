@props(['showProductName' => true])
<span class="sc-logo-frame">
    <img class="sc-logo-image" src="{{ asset('images/branding/style-scout-ph-logo-transparent.png') }}" alt="Style Scout PH" width="1254" height="1254" decoding="async">
</span>
@if ($showProductName)
    <span class="sc-brand-product">InvenPOS</span>
@endif
