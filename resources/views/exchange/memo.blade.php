<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exchange Memo - {{ $exchange->sale->receipt_no }}</title>
    <style>
        /* --- ON SCREEN STYLES --- */
        body { 
            font-family: Arial, Helvetica, sans-serif; 
            background-color: #f4f4f4;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 40px 20px;
            margin: 0;
        }

        .memo-card {
            background: white;
            width: 100%;
            max-width: 320px;
            padding: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
            border-radius: 8px;
            font-size: 12px;
        }

        .memo-card { overflow-wrap:anywhere; }
        .flex span:last-child { white-space:nowrap; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .border-bottom { border-bottom: 1px dashed #555; padding-bottom: 8px; margin-bottom: 8px; }
        .flex { display: flex; justify-content: space-between; margin-bottom: 4px; gap: 8px; }
        .title { font-size: 14px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px; }
        
        .print-btn {
            margin-top: 20px;
            padding: 10px 30px;
            background-color: #198754;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            border: none;
            font-weight: bold;
            font-size: 16px;
            cursor: pointer;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }

        /* --- PRINT STYLES --- */
        @media print {
            /* Let the browser handle the page size, but set margins to 0 */
            @page { margin: 0; }
            
            body { 
                background: white; 
                padding: 0; 
                margin: 0;
                display: flex; 
                justify-content: center; /* Centers the receipt on the paper */
            }
            
            .memo-card { 
                box-shadow: none; 
                border-radius: 0; 
                width: 48mm; /* Strict width for thermal printer */
                padding: 2mm 1.5mm; 
                font-size: 10px; 
                margin: 0; /* No extra margins */
                max-width: none;
            }
            
            .print-btn { 
                display: none; 
            }
        }
    </style>
</head>
<body>

    <div class="memo-card">
        <div class="text-center border-bottom">
            <div class="fw-bold title">EXCHANGE MEMO</div>
            <div>{{ config('store.name', 'InvenPOS') }}</div>
            <div>{{ $exchange->created_at->format('d/m/Y h:i A') }}</div>
        </div>

        <div class="border-bottom">
            <div class="flex"><span>Orig:</span> <span class="fw-bold">{{ $exchange->sale->receipt_no }}</span></div>
            <div class="flex"><span>Cashier:</span> <span>{{ $exchange->user->name ?? 'Former staff' }}</span></div>
            @if($exchange->reason)
                <div class="flex"><span>Reason:</span> <span>{{ $exchange->reason }}</span></div>
            @endif
        </div>

        <div class="border-bottom">
            <div class="fw-bold" style="margin-bottom: 4px;">RETURNED:</div>
            @foreach($returnedItems as $ret)
                <div class="flex">
                    <span style="word-break: break-word; padding-right: 5px;">{{ $ret->saleItem->p_name ?? 'Item' }}</span>
                    <span>x{{ $ret->quantity }}</span>
                </div>
            @endforeach
        </div>

        <div class="border-bottom">
            <div class="fw-bold" style="margin-bottom: 4px;">GIVEN:</div>
            @if($exchange->replacements->isNotEmpty())
                @foreach($exchange->replacements as $given)
                    <div class="flex"><span>{{ $given->product_name }} ({{ $given->sku }})</span><span>x{{ $given->quantity }}</span></div>
                    <div class="flex"><span>₱{{ number_format($given->unit_price, 2) }} each</span><span>₱{{ number_format($given->line_total, 2) }}</span></div>
                @endforeach
            @else
                @if($legacyDetails)<div>Historical replacement list matched by time.</div>@endif
                @if($givenItems->isEmpty())<div>Replacement details are unavailable for this older exchange.</div>@endif
                @foreach($givenItems as $given)
                    <div class="flex">
                        <span style="word-break: break-word; padding-right: 5px;">{{ $given->product->p_name ?? 'Item' }}</span>
                        <span>x{{ abs($given->quantity_change) }}</span>
                    </div>
                @endforeach
            @endif
        </div>

        @if($exchange->replacements->isNotEmpty())
        <div class="flex"><span>Return credit:</span><span>₱{{ number_format($exchange->return_credit, 2) }}</span></div>
        <div class="flex"><span>Replacement value:</span><span>₱{{ number_format($exchange->replacement_total, 2) }}</span></div>
        @endif
        @foreach($exchange->payments as $payment)
        <div class="flex"><span>{{ ucfirst(str_replace('_', ' ', $payment->m_payment)) }} top-up:</span><span>₱{{ number_format($payment->amount, 2) }}</span></div>
        @if($payment->reference_no)<div>Reference: {{ $payment->reference_no }}</div>@endif
        @endforeach
        @if($exchange->top_up_amount > 0)
        <div class="flex"><span>Received:</span><span>₱{{ number_format($exchange->amount_received, 2) }}</span></div>
        <div class="flex"><span>Cash change:</span><span>₱{{ number_format($exchange->change_amount, 2) }}</span></div>
        @endif
        <div class="text-center mt-2 fw-bold">
            ADDITIONAL PAYMENT: ₱{{ number_format($exchange->top_up_amount, 2) }}
        </div>
        
        <div class="text-center" style="font-size: 9px; margin-top: 10px; color: #666;">
            * No refunds. *<br>
            Keep this memo for future reference.
        </div>
    </div>

    <button class="print-btn" onclick="window.print()">Print Memo</button>

</body>
</html>