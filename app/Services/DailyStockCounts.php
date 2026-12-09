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

    public function record(Carbon $day): ?object
    {
        return DB::table('daily_stock_counts')->where('count_date', $day->toDateString())->first();
    }

    public function correctionsBetween(Carbon $from, Carbon $to): Collection
    {
        return DB::table('stock_count_corrections')
            ->whereBetween('count_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public function save(Carbon $day, array $counts, ?float $cash, int $revision, ?string $reason, \App\Models\User $user): void
    {
        $date = $day->toDateString();
        $values = ['quantities' => json_encode((object) $counts, JSON_THROW_ON_ERROR), 'counted_cash' => $cash];
        DB::transaction(function () use ($date, $values, $revision, $reason, $user) {
            $rows = DB::table('daily_stock_counts')->where('count_date', $date);
            if ($revision === 0) {
                if (DB::table('daily_stock_counts')->insertOrIgnore(['count_date' => $date] + $values)) {
                    return;
                }
            } else {
                $previous = (clone $rows)->lockForUpdate()->first();
                if ($previous && (int) $previous->revision === $revision
                    && $rows->where('revision', $revision)->update($values + ['revision' => $revision + 1])) {
                    DB::table('stock_count_corrections')->insert([
                        'count_date' => $date, 'user_id' => $user->id, 'user_name' => $user->name, 'reason' => $reason ?? '',
                        'previous_quantities' => $previous->quantities, 'previous_cash' => $previous->counted_cash,
                        'created_at' => now(),
                    ]);
                    return;
                }
            }

            throw \Illuminate\Validation\ValidationException::withMessages([
                'actual_stock' => 'A count already exists or has changed. Refresh the report and reopen Export Reports.',
            ]);
        }, 5);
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
