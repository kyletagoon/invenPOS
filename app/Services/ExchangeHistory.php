<?php

namespace App\Services;

use App\Models\Exchange;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ExchangeHistory
{
    public function rows(Carbon $from, Carbon $to): Collection
    {
        return Exchange::with(['sale', 'user', 'items.saleItem', 'items.product', 'givenMovements.product'])
            ->whereBetween('created_at', [$from, $to])->orderByDesc('created_at')->get()
            ->map(fn ($exchange) => [
                'id' => $exchange->id,
                'receipt' => $exchange->sale?->receipt_no ?? 'Deleted sale',
                'time' => $exchange->created_at->format('Y-m-d H:i'),
                'staff' => $exchange->user?->name ?? '-',
                'returned' => $exchange->items->map(fn ($item) => $item->quantity.' × '.($item->saleItem?->p_name ?? $item->product?->p_name ?? 'Deleted item').' ('.$item->item_condition.')')->implode('; '),
                'given' => $exchange->replacementDetails()->map(fn ($movement) => abs($movement->quantity_change).' × '.($movement->product?->p_name ?? 'Deleted item'))->implode('; '),
                'reason' => $exchange->reason ?? '',
            ]);
    }
}
