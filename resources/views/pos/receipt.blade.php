@extends('layouts.bootstrap')
@section('title', 'Receipt ' . $sale->receipt_no)

@section('content')
<div class="mx-auto" style="max-width:480px">
  <h4 class="text-center">InvenPOS</h4>
  <p class="text-center mb-1">Receipt {{ $sale->receipt_no }}</p>
  <p class="text-center text-muted">{{ $sale->created_at->format('M d, Y h:i A') }} · Cashier: {{ $sale->cashier->name ?? '-' }}</p>

  <table class="table table-sm">
    <thead><tr><th>Item</th><th>Qty</th><th class="text-end">Total</th></tr></thead>
    <tbody>
      @foreach ($sale->items as $item)
        <tr>
          <td>{{ $item->p_name }}
            @if ($item->discount > 0)<br><small class="text-muted">discount -{{ number_format($item->discount, 2) }}</small>@endif
          </td>
          <td>{{ $item->quantity }}</td>
          <td class="text-end">{{ number_format($item->line_total, 2) }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ number_format($sale->subtotal, 2) }}</span></div>
  <div class="d-flex justify-content-between"><span>Order discount</span><span>-{{ number_format($sale->discount, 2) }}</span></div>
  <div class="d-flex justify-content-between fs-5"><strong>Total</strong><strong>{{ number_format($sale->total, 2) }}</strong></div>
  <hr>
  @foreach ($sale->payments as $p)
    <div class="d-flex justify-content-between"><span>{{ ucfirst($p->m_payment) }}</span><span>{{ number_format($p->amount, 2) }}</span></div>
  @endforeach
  @if ($change > 0)
    <div class="d-flex justify-content-between fw-bold"><span>Change</span><span>{{ number_format($change, 2) }}</span></div>
  @endif

  <div class="d-flex gap-2 mt-4 d-print-none">
    <button class="btn btn-outline-secondary" onclick="window.print()">Print</button>
    <a class="btn btn-success" href="{{ route('pos.index') }}">New sale</a>
  </div>
</div>
@endsection