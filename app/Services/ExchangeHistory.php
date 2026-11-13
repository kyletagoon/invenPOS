<?php

namespace App\Services;

use App\Models\Exchange;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ExchangeHistory
{
    public function rows(Carbon $from, Carbon $to): Collection
    {
        return Exchange::with(['sale', 'user', 'items.saleItem', 'items.product', 'givenMovements.product', 'replacements', 'payments'])
            ->whereBetween('created_at', [$from, $to])->orderByDesc('created_at')->get()
            ->map(fn ($exchange) => [
                'id' => $exchange->id,
                'receipt' => $exchange->sale?->receipt_no ?? 'Deleted sale',
                'time' => $exchange->created_at->format('Y-m-d H:i'),
                'staff' => $exchange->user?->name ?? '-',
                'returned' => $exchange->items->map(fn ($item) => $item->quantity.' × '.($item->saleItem?->p_name ?? $item->product?->p_name ?? 'Deleted item').' ('.$item->item_condition.')')->implode('; '),
                'given' => $exchange->replacements->isNotEmpty() ? $exchange->replacements->map(fn ($row) => $row->quantity.' × '.$row->product_name.' ('.$row->sku.') @ '.number_format((float) $row->unit_price, 2))->implode('; ') : $exchange->replacementDetails()->map(fn ($movement) => abs($movement->quantity_change).' × '.($movement->product?->p_name ?? 'Deleted item'))->implode('; '),
                'credit' => $exchange->return_credit === null ? null : (float) $exchange->return_credit, 'replacement_total' => $exchange->replacement_total === null ? null : (float) $exchange->replacement_total,
                'topup' => (float) $exchange->top_up_amount,
                'payments' => $exchange->payments->map(fn ($pay) => $pay->m_payment.': '.$pay->amount.($pay->reference_no ? ' ('.$pay->reference_no.')' : ''))->implode('; '),
                'reason' => $exchange->reason ?? '',
            ]);
    }
}
