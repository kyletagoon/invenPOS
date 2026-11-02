@extends('layouts.bootstrap')
@section('title', 'Receipt ' . $sale->receipt_no)

@section('content')
@php
    // Receipt width in mm. 48 fits a 58 mm roll. For an 80 mm roll add 'receipt_width' => 72 to config/store.php
    $width = (int) config('store.receipt_width', 48);
@endphp
<style>
    @page { margin: 0; }
    @media print {
        nav, .d-print-none { display: none !important; }
        html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
        main.container { max-width: none !important; width: 100% !important; padding: 0 !important; margin: 0 !important; }
        .receipt { width: {{ $width }}mm !important; max-width: none !important; margin: 0 auto !important; padding: 3mm 1.5mm !important; font-size: 11px; box-shadow: none !important; }
        .receipt .total-line { font-size: 15px !important; }
    }
    .receipt { font-family: Arial, Helvetica, sans-serif; font-size: 13px; padding: 16px; max-width: 380px; box-sizing: border-box; }
    .receipt .line { display: flex; justify-content: space-between; gap: 6px; }
    .receipt .line span:last-child { white-space: nowrap; }
    .receipt .sep { border-top: 1px dashed #555; margin: 8px 0; }
    .receipt .center { text-align: center; }
    .receipt .name { word-break: break-word; }
    .receipt svg { max-width: 100%; height: auto; }
</style>

@php
    // A reprint opened from the Receipts page
    $isCopy = request()->boolean('copy');

    // The stored cash amount is net of change. On the receipt, show what the customer actually handed over.
    $lastCashId = $sale->payments->where('m_payment', 'cash')->last()?->id;
    $logo = config('store.logo');

    // VAT figures saved at checkout (old sales have none)
    $vatRate   = (float) ($sale->vat_rate ?? 0);
    $vatAmount = (float) ($sale->vat_amount ?? 0);
    $vatable   = round((float) $sale->total - $vatAmount, 2);

    // Exchange: returned lines have a negative quantity
    $credit     = abs((float) $sale->items->where('quantity', '<', 0)->sum('line_total'));
    $isExchange = $credit > 0;
    $subtotalShown = $isExchange ? round((float) $sale->subtotal + $credit, 2) : (float) $sale->subtotal;
@endphp

<div class="receipt mx-auto bg-white">
    @if ($isCopy)
        <div class="center">
            <strong>*** REPRINT / COPY ***</strong><br>
            <small>Printed {{ now()->format('d/m/Y h:i a') }} by {{ auth()->user()->name }}</small>
        </div>
        <div class="sep"></div>
    @endif

    <div class="center">
        @if ($logo && file_exists(public_path($logo)))
            <img src="{{ asset($logo) }}" alt="" style="max-height:60px;max-width:100%"><br>
        @endif
        <strong style="font-size:16px">{{ config('store.name') }}</strong><br>
        {{ config('store.address') }}<br>
        @if (config('store.tax_no'))Tax No.: {{ config('store.tax_no') }}<br>@endif
        {{ config('store.contact') }}<br>
        @if (config('store.email')){{ config('store.email') }}@endif
    </div>

    <div class="sep"></div>
    Receipt No.: {{ $sale->receipt_no }}<br>
    {{ $sale->created_at->format('d/m/Y h:i:s a') }}<br>
    Cashier: {{ $sale->cashier->name ?? '-' }}
    @if ($sale->status === 'voided')
        <br><strong>*** VOIDED ***</strong>
    @endif
    @if ($isExchange && $sale->exchangeOf)
        <br><strong>EXCHANGE</strong> for: {{ $sale->exchangeOf->receipt_no }}
    @endif
    <div class="sep"></div>

    @foreach ($sale->items as $item)
        @if ($item->quantity < 0)
            <div class="name">Returned: {{ $item->p_name }}</div>
            <div class="line">
                <span>{{ abs($item->quantity) }} {{ abs($item->quantity) == 1 ? 'pc' : 'pcs' }} x ₱{{ number_format($item->unit_price, 2) }}</span>
                <span>-₱{{ number_format(abs($item->line_total), 2) }}</span>
            </div>
        @else
            <div class="name">{{ $item->p_name }}</div>
            <div class="line">
                <span>{{ $item->quantity }} {{ $item->quantity == 1 ? 'pc' : 'pcs' }} x ₱{{ number_format($item->unit_price, 2) }}</span>
                <span>₱{{ number_format($item->quantity * $item->unit_price, 2) }}</span>
            </div>
            @if ($item->discount > 0)
                <div class="line"><span>&nbsp;&nbsp;Discount</span><span>-₱{{ number_format($item->discount, 2) }}</span></div>
            @endif
        @endif
    @endforeach

    <div class="sep"></div>
    <div>Items count: {{ $sale->items->where('quantity', '>', 0)->sum('quantity') }}</div>
    <div class="line"><span>Subtotal</span><span>₱{{ number_format($subtotalShown, 2) }}</span></div>
    @if ($sale->discount > 0)
        <div class="line"><span>Order discount</span><span>-₱{{ number_format($sale->discount, 2) }}</span></div>
    @endif
    @if ($isExchange)
        <div class="line"><span>Exchange credit</span><span>-₱{{ number_format($credit, 2) }}</span></div>
    @endif
    <div class="line total-line" style="font-size:18px;font-weight:bold">
        <span>TOTAL:</span><span>₱{{ number_format($sale->total, 2) }}</span>
    </div>

    @if ($vatRate > 0)
        <div class="sep"></div>
        <div class="line"><span>VATable Sales</span><span>₱{{ number_format($vatable, 2) }}</span></div>
        <div class="line"><span>VAT ({{ rtrim(rtrim(number_format($vatRate, 2), '0'), '.') }}%)</span><span>₱{{ number_format($vatAmount, 2) }}</span></div>
    @endif

    <div class="sep"></div>
    @forelse ($sale->payments as $p)
        <div class="line">
            <span>
                {{ ucfirst(str_replace('_', ' ', $p->m_payment)) }}:
                @if ($p->m_payment === 'other' && $p->reference_no)({{ $p->reference_no }})@endif
            </span>
            <span>₱{{ number_format($p->amount + ($p->id === $lastCashId ? $change : 0), 2) }}</span>
        </div>
        @if ($p->m_payment !== 'other' && $p->reference_no)
            <div><small>Ref: {{ $p->reference_no }}</small></div>
        @endif
    @empty
        <div>No payment due (even exchange)</div>
    @endforelse
    @if ($change > 0)
        <div class="line"><strong>Change:</strong><strong>₱{{ number_format($change, 2) }}</strong></div>
    @endif

    <div class="sep"></div>
    <div class="center">
        {!! \App\Services\QrCode::svg($sale->receipt_no, 110) !!}<br>
        <small>{{ $sale->receipt_no }}</small><br>
        <small>Scan for exchange</small>
    </div>

    <div class="sep"></div>
    <div style="font-size:10px">
        <strong>EXCHANGE POLICY</strong><br>
        - No refunds. Exchange only.<br>
        - Items may be exchanged within {{ config('store.exchange_hours', 24) }} hours of purchase.<br>
        - Please bring this receipt. The price difference, if any, must be paid.
    </div>

    <div class="center mt-2">
        {{ config('store.footer') }}<br>
        <small>{{ config('store.notice') }}</small>
    </div>

    @if ($isCopy)
        <div class="sep"></div>
        <div class="center"><strong>*** COPY - NOT AN ORIGINAL RECEIPT ***</strong></div>
    @endif
</div>

<div class="d-flex gap-2 mt-4 justify-content-center d-print-none">
    <button class="btn btn-outline-secondary" onclick="window.print()">Print</button>
    @if ($isCopy)
        <a class="btn btn-success" href="{{ route('receipts.index') }}">Back to receipts</a>
    @else
        <a class="btn btn-success" href="{{ route('pos.index') }}">New sale</a>
    @endif
</div>
@endsection