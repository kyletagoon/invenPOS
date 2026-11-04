<?php

namespace App\Bell;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;

/** Products that are low or out of stock. Everyone sees them. */
class LowStockBellSource implements BellSource
{
    public function items(User $user): array
    {
        $low  = Product::lowStock()->orderBy('p_quantity')->limit(10)->get();
        $last = StockMovement::whereIn('product_id', $low->pluck('id'))
            ->selectRaw('product_id, MAX(created_at) as t')
            ->groupBy('product_id')
            ->pluck('t', 'product_id');

        $items = [];
        foreach ($low as $p) {
            $time = isset($last[$p->id])
                ? Carbon::parse($last[$p->id])
                : ($p->updated_at ?? $p->created_at ?? now()->subYear());

            $items[] = [
                'type'  => 'low',
                'title' => $p->p_quantity < 1 ? "Out of stock: {$p->p_name}" : "Low stock: {$p->p_name}",
                'body'  => $p->p_quantity < 1
                    ? 'No more left. Restock needed.'
                    : "Only {$p->p_quantity} left (reorder at {$p->reorder_level}).",
                'time'  => $time,
                'url'   => route('low-stock.index'),
            ];
        }

        return $items;
    }
}
