<?php

namespace App\Support;

use App\Models\DamagedItem;
use App\Models\CashOpening;
use App\Models\Exchange;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\VoidLog;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportPeriod
{
    public static function range(string $period): array
    {
        $to = now()->endOfDay();
        $from = match ($period) {
            'week', '7_days' => now()->subDays(6)->startOfDay(),
            'month', 'this_month' => now()->startOfMonth(),
            'last_month' => now()->startOfMonth()->subMonth(),
            '3_months' => now()->startOfMonth()->subMonthsNoOverflow(2),
            '6_months' => now()->startOfMonth()->subMonthsNoOverflow(5),
            'this_year' => now()->startOfYear(),
            'all_time' => self::oldestRecord(),
            default => now()->startOfDay(),
        };
        if ($period === 'last_month') {
            $to = $from->copy()->endOfMonth();
        }

        return [$from, $to];
    }

    private static function oldestRecord(): Carbon
    {
        $oldest = collect([
            Sale::min('created_at'), Product::min('created_at'),
            StockMovement::min('created_at'), Exchange::min('created_at'),
            Expense::min('created_at'), VoidLog::min('created_at'),
            StockRequest::min('created_at'), DamagedItem::min('created_at'),
            Remittance::min('remitted_at'),
            Expense::min('expense_date'), CashOpening::min('business_date'),
        ])->filter()->min();

        return Carbon::parse($oldest ?? now())->min(now())->startOfDay();
    }

    public static function resolve(Request $request, string $default = 'today'): array
    {
        $period = $request->input('period') ?? $default;
        [$from, $to] = self::range($period);
        if ($request->filled('from') || $request->filled('to')) {
            $givenFrom = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : $from;
            $givenTo = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : $to;
            if ($givenFrom->gt($givenTo)) {
                [$givenFrom, $givenTo] = [$givenTo->copy()->startOfDay(), $givenFrom->copy()->endOfDay()];
            }
            if (! $givenFrom->isSameDay($from) || ! $givenTo->isSameDay($to)) {
                $period = 'custom';
            }
            [$from, $to] = [$givenFrom, $givenTo];
        }

        return [$period, $from, $to];
    }

    public static function summarized(string $period): bool
    {
        return in_array($period, ['month', 'this_month', 'last_month', '3_months', '6_months', 'this_year', 'all_time']);
    }
}
