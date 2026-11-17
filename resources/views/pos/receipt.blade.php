@inject('qr', 'App\Contracts\QrSvgGenerator')
@extends('layouts.bootstrap')
@section('title', 'Receipt ' . $sale->receipt_no)

@section('content')
@php
    $width = (int) config('store.receipt_width', 48);
@endphp
<link rel="stylesheet" href="{{ asset('css/frontend/pos-receipt.css') }}">

@php
    $isCopy = request()->boolean('copy');
    $lastCashId = $sale->payments->where('m_payment', 'cash')->last()?->id;
    $logo = config('store.logo');
    $vatRate   = (float) ($sale->vat_rate ?? 0);
    $vatAmount = (float) ($sale->vat_amount ?? 0);
    $vatable   = round((float) $sale->total - $vatAmount, 2);
    $credit     = abs((float) $sale->items->where('quantity', '<', 0)->sum('line_total'));
    $isExchange = $credit > 0;
    $subtotalShown = $isExchange ? round((float) $sale->subtotal + $credit, 2) : (float) $sale->subtotal;
@endphp

<div class="receipt bg-white" style="--receipt-width: {{ $width }}mm">
    @if ($isCopy)
        <div class="center">
            <strong>*** REPRINT / COPY ***</strong><br>
            <small>Printed {{ now()->format('d/m/Y h:i a') }}</small>
        </div>
        <div class="sep"></div>
    @endif

    <div class="center">
        @if ($logo && file_exists(public_path($logo)))
            <img src="{{ asset($logo) }}" alt="{{ config('store.name') }}" class="view-max-height-50px-max-width-100"><br>
        @else
            <div class="sc-receipt-logo"><x-frontend.brand :show-product-name="false" /></div>
        @endif
        <strong  class="view-font-size-14px">{{ config('store.name') }}</strong><br>
        {{ config('store.address') }}<br>
        @if (config('store.tax_no'))Tax No.: {{ config('store.tax_no') }}<br>@endif
        {{ config('store.contact') }}
    </div>

    <div class="sep"></div>
    Receipt: {{ $sale->receipt_no }}<br>
    Date: {{ $sale->created_at->format('d/m/Y h:i:s a') }}<br>
    Cashier: {{ $sale->cashier->name ?? '-' }}
    @if ($sale->status === 'voided')
        <br><strong>*** VOIDED ***</strong>
    @endif
    <div class="sep"></div>

    @foreach ($sale->items as $item)
        @if ($item->quantity < 0)
            <div class="name">Returned: {{ $item->p_name }}</div>
            <div class="line">
                <span>{{ abs($item->quantity) }} x ₱{{ number_format($item->unit_price, 2) }}</span>
                <span>-₱{{ number_format(abs($item->line_total), 2) }}</span>
            </div>
        @else
            <div class="name">{{ $item->p_name }}</div>
            <div class="line">
                <span>{{ $item->quantity }} x ₱{{ number_format($item->unit_price, 2) }}</span>
                <span>₱{{ number_format($item->quantity * $item->unit_price, 2) }}</span>
            </div>
            @if ($item->discount > 0)
                <div class="line"><span>&nbsp;&nbsp;Discount</span><span>-₱{{ number_format($item->discount, 2) }}</span></div>
            @endif
        @endif
    @endforeach

    <div class="sep"></div>
    <div class="line"><span>Subtotal</span><span>₱{{ number_format($subtotalShown, 2) }}</span></div>
    @if ($sale->discount > 0)
        <div class="line"><span>Order disc</span><span>-₱{{ number_format($sale->discount, 2) }}</span></div>
    @endif
    <div class="line total-line view-font-size-16px-font-weight-bold" >
        <span>TOTAL:</span><span>₱{{ number_format($sale->total, 2) }}</span>
    </div>

    @if ($vatRate > 0)
        <div class="sep"></div>
        <div class="line"><span>VATable</span><span>₱{{ number_format($vatable, 2) }}</span></div>
        <div class="line"><span>VAT ({{ rtrim(rtrim(number_format($vatRate, 2, '.', ''), '0'), '.') }}%)</span><span>₱{{ number_format($vatAmount, 2) }}</span></div>
    @endif

    <div class="sep"></div>
    @forelse ($sale->payments as $p)
        <div class="line">
            <span>{{ ucfirst(str_replace('_', ' ', $p->m_payment)) }}:</span>
            <span>₱{{ number_format($p->amount + ($p->id === $lastCashId ? $change : 0), 2) }}</span>
        </div>
        @if($p->reference_no)<div  class="view-font-size-9px-overflow-wrap-anywhere">Ref: {{ $p->reference_no }}</div>@endif
    @empty
        <div>No payment due</div>
    @endforelse
    @if ($change > 0)
        <div class="line"><strong>Change:</strong><strong>₱{{ number_format($change, 2) }}</strong></div>
    @endif

    <div class="sep"></div>
    <div class="center">
        {!! $qr->svg($sale->receipt_no, 130) !!}<br>
        <small>Scan for exchange</small>
    </div>

    <div class="sep"></div>
    <div  class="view-font-size-8px">
        <strong>EXCHANGE POLICY</strong><br>
        - Exchange for the same or higher total replacement value. No refunds or unused credit.<br>
        - Return credit is based on the original amount paid after discounts. Current prices apply to all replacements.<br>
        - Different items and quantities are allowed. Pay any difference in value.<br>
        - Quantities cannot exceed the original purchase less previous exchanges.<br>
        - Within {{ config('store.exchange_hours', 24) }} hours.<br>
        - Keep this receipt.
    </div>

    <div class="center mt-2 view-font-size-9px" >
        {{ config('store.footer') }}
    </div>
</div>

<div class="mt-3 d-print-none text-center">
@foreach($sale->payments as $payment)
    @if($payment->receipt_evidence_id)
    <div><a href="{{ route('payment-evidence.show',$payment->receipt_evidence_id) }}" target="_blank" rel="noopener">View {{ ucfirst($payment->m_payment) }} payment receipt image</a><span class="small"> · Manually verified by cashier</span></div>
    @endif
@endforeach
</div>
<div class="d-flex gap-2 mt-4 justify-content-center d-print-none">
    <button class="btn btn-outline-secondary" data-action="print">Print</button>
    @if ($isCopy)
        <a class="btn btn-success" href="{{ route('receipts.index') }}">Back</a>
    @else
        <a class="btn btn-success" href="{{ route('pos.index') }}">New sale</a>
    @endif
</div>
@endsection