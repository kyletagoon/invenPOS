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
    $paymentMethods = \App\Support\ReceiptPayment::displayMethods($sale->payments);
    $paymentSummary = count($paymentMethods) > 1 ? 'Mixed'
        : ($paymentMethods[0] ?? ((float) $sale->total === 0.0 ? 'No payment due' : 'Payment not recorded'));
    $cashPayments = $sale->payments->where('m_payment', 'cash');
    $vatRate   = (float) ($sale->vat_rate ?? 0);
    $vatAmount = (float) ($sale->vat_amount ?? 0);
    $vatable   = round((float) $sale->total - $vatAmount, 2);
    $credit     = abs((float) $sale->items->where('quantity', '<', 0)->sum('line_total'));
    $isExchange = $credit > 0;
    $subtotalShown = $isExchange ? round((float) $sale->subtotal + $credit, 2) : (float) $sale->subtotal;
@endphp

<div class="receipt" data-receipt-number="{{ $sale->receipt_no }}" style="--receipt-width: {{ $width }}mm">
    <div class="center">
        <strong  class="view-font-size-14px">{{ config('store.name') }}</strong><br>
        {{ config('store.address') }}<br>
        @if (config('store.tax_no'))Tax No.: {{ config('store.tax_no') }}<br>@endif
        {{ config('store.contact') }}
    </div>

    <div class="sep"></div>
    <strong class="receipt-number">Receipt: {{ $sale->receipt_no }}</strong><br>
    Date: {{ $sale->created_at->format('d/m/Y h:i:s a') }}<br>
    Cashier: {{ $sale->cashier->name ?? '-' }}<br>
    <strong class="receipt-payment-method">Payment: {{ $paymentSummary }}</strong>
    @if(count($paymentMethods) > 1)
        <div class="receipt-payment-details">Methods: {{ implode(' + ', $paymentMethods) }}</div>
    @endif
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
    @if ($cashPayments->isNotEmpty() || $change > 0)
        <div class="line">
            <span>{{ $sale->cash_change === null ? 'Cash applied' : 'Cash received' }}:</span>
            <span>&#8369;{{ number_format($cashPayments->sum('amount') + $change, 2) }}</span>
        </div>
    @endif
    @foreach ($sale->payments->where('m_payment', '!=', 'cash') as $p)
        <div class="line">
            <span>{{ \App\Support\ReceiptPayment::displayMethods([$p])[0] ?? ucfirst(str_replace('_', ' ', $p->m_payment)) }}:</span>
            <span>₱{{ number_format($p->amount, 2) }}</span>
        </div>
        @if($p->reference_no)<div  class="view-font-size-9px-overflow-wrap-anywhere">Ref: {{ auth()->user()->hasRole('admin') ? $p->reference_no : \App\Support\PaymentReference::masked($p->reference_no) }}</div>@endif
    @endforeach
    @if ($sale->payments->isEmpty() && $change == 0)
        <div>No payment due</div>
    @endif
    @if ($sale->cash_change !== null && ($cashPayments->isNotEmpty() || $change > 0))
        <div class="line"><strong>Change:</strong><strong>₱{{ number_format($change, 2) }}</strong></div>
    @elseif ($cashPayments->isNotEmpty() && $sale->cash_change === null)
        <div class="small">Cash received and change were not recorded for this receipt.</div>
    @endif

    <div class="sep"></div>
    <div class="center">
        {!! $qr->svg($sale->receipt_no, 90) !!}<br>
        <small>Scan for exchange</small>
    </div>

    <div class="sep"></div>
    <div class="center mt-2 view-font-size-9px" >
        {{ config('store.footer') }}
    </div>
</div>

<div class="mt-3 d-print-none text-center">
    <details class="mb-2">
        <summary>Exchange policy</summary>
        <p>Keep your receipt for exchanges within {{ config('store.exchange_hours', 24) }} hours.
            Return credit is based on the original amount paid after discounts.
            Current prices apply to all replacements. Pay any difference in value.
            No refunds or unused credit.</p>
    </details>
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
