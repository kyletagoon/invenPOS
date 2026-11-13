<?php

namespace App\Services;

use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Uses receipt snapshots and allocates each order discount once, in cents. */
class SalesLedger
{
    public function byProduct(Carbon $from, Carbon $to): Collection
    {
        $rows = collect();
        $sales = Sale::with('items')->where('status', Sale::STATUS_COMPLETED)->whereBetween('created_at', [$from, $to])->get();
        foreach ($sales as $sale) {
            $remainingBase = (int) round($sale->items->sum('line_total') * 100);
            $remainingDiscount = (int) round((float) $sale->discount * 100);
            foreach ($sale->items->sortBy('id') as $item) {
                $base = (int) round((float) $item->line_total * 100);
                $allocation = $remainingBase > 0 ? (int) round($remainingDiscount * $base / $remainingBase) : 0;
                $remainingBase -= $base;
                $remainingDiscount -= $allocation;
                $key = $item->product_id ?? 'deleted:'.$item->p_name;
                $row = $rows->get($key, ['id' => $key, 'name' => $item->p_name, 'qty' => 0, 'gross_cents' => 0, 'net_cents' => 0]);
                $row['qty'] += $item->quantity;
                $row['gross_cents'] += (int) round((float) $item->unit_price * $item->quantity * 100);
                $row['net_cents'] += $base - $allocation;
                $rows->put($key, $row);
            }
        }

        return $rows->map(fn ($row) => $row + ['gross' => $row['gross_cents'] / 100,
            'net' => $row['net_cents'] / 100, 'discount' => ($row['gross_cents'] - $row['net_cents']) / 100,
            'price' => $row['qty'] > 0 ? $row['gross_cents'] / 100 / $row['qty'] : 0]);
    }
}
