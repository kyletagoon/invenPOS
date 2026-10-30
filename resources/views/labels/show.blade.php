@extends('layouts.bootstrap')
@section('title', 'Label ' . $product->p_name)

@section('content')
<style>
    @page { size: A4; margin: 8mm; }
    @media print {
        nav, .d-print-none { display: none !important; }
        body { background: #fff !important; }
        main.container { max-width: none !important; padding: 0 !important; margin: 0 !important; }
    }
    .labels { display: grid; grid-template-columns: repeat(auto-fill, 45mm); gap: 3mm; }
    .label { width: 45mm; padding: 2mm; border: 1px dashed #999; text-align: center; font-family: Arial, Helvetica, sans-serif; break-inside: avoid; background: #fff; }
    .label svg { width: 28mm; height: 28mm; }
    .label .n { font-size: 11px; font-weight: bold; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
    .label .p { font-size: 14px; font-weight: bold; }
    .label .s { font-size: 9px; color: #444; }
</style>

<div class="d-print-none mb-3">
    <h2>Print label</h2>
    <form method="GET" class="d-flex gap-2 align-items-center flex-wrap">
        <label class="mb-0">Copies</label>
        <input type="number" name="copies" min="1" max="60" value="{{ $copies }}" class="form-control" style="width:90px">
        <button class="btn btn-outline-secondary">Update</button>
        <button type="button" class="btn btn-dark" onclick="window.print()">Print</button>
        <a href="{{ route('products.index') }}" class="btn btn-link">Back to products</a>
    </form>
    <p class="text-muted small mt-2">Print on sticker paper or plain paper and cut along the dashed lines. The QR code holds the SKU only.</p>
</div>

<div class="labels">
    @for ($i = 0; $i < $copies; $i++)
        <div class="label">
            {!! \App\Services\QrCode::svg($product->sku ?: (string) $product->id, 110) !!}
            <div class="n">{{ $product->p_name }}</div>
            <div class="p">₱{{ number_format($product->selling_price, 2) }}</div>
            <div class="s">{{ $product->sku }}</div>
        </div>
    @endfor
</div>
@endsection