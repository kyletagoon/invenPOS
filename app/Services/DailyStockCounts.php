<?php

namespace App\Services;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DailyStockCounts
{
    public function forDay(Carbon $day): array
    {
        $quantities = DB::table('daily_stock_counts')
            ->where('count_date', $day->toDateString())->value('quantities');

        return json_decode($quantities ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }

    public function save(Carbon $day, array $counts): void
    {
        DB::table('daily_stock_counts')->upsert([
            'count_date' => $day->toDateString(),
            'quantities' => json_encode((object) $counts, JSON_THROW_ON_ERROR),
        ], ['count_date'], ['quantities']);
    }

    public function products(Carbon $day): Collection
    {
        $start = $day->copy()->startOfDay();
        $end = $day->copy()->endOfDay();
        $previous = $this->forDay($day->copy()->subDay());
        $changes = DB::table('stock_movements')->where('created_at', '>=', $start)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity_change) AS since_start, SUM(CASE WHEN created_at <= ? THEN quantity_change ELSE 0 END) AS during_day', [$end])
            ->get()->keyBy('product_id');

        return Product::orderBy('p_name')->get(['id', 'p_name', 'p_quantity'])
            ->map(function (Product $product) use ($previous, $changes) {
                $movement = $changes->get($product->id);
                $opening = $previous[$product->id] ?? ((int) $product->p_quantity - (int) ($movement->since_start ?? 0));
                $product->ending_stock = $opening + (int) ($movement->during_day ?? 0);

                return $product;
            });
    }
}
