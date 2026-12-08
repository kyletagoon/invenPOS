<?php

namespace App\Services;

use Carbon\Carbon;

class DashboardSalesOverview
{
    public function __construct(private ReportService $reports) {}

    public function for(array $filters = []): array
    {
        $period = $filters['sales_period'] ?? 'week';
        $to = now()->endOfDay();
        $from = match ($period) {
            'month' => now()->startOfMonth(),
            'year' => now()->startOfYear(),
            'custom' => Carbon::parse($filters['sales_from'])->startOfDay(),
            default => now()->subDays(6)->startOfDay(),
        };
        if ($period === 'custom') {
            $to = Carbon::parse($filters['sales_to'])->endOfDay();
        }

        $monthly = $period === 'year' || $from->diffInDays($to) > 62;
        $rows = $this->reports->dailySales($from, $to);
        $buckets = [];
        foreach ($rows as $row) {
            $key = $monthly ? substr($row->day, 0, 7) : $row->day;
            $buckets[$key] = ($buckets[$key] ?? 0) + (float) $row->total;
        }
        $labels = $fullLabels = $totals = [];
        $cursor = $monthly ? $from->copy()->startOfMonth() : $from->copy()->startOfDay();
        while ($cursor->lte($to)) {
            $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
            $labels[] = $cursor->format($monthly ? ($period === 'year' ? 'M' : 'M Y') : ($period === 'week' ? 'D' : 'M j'));
            $fullLabels[] = $cursor->format($monthly ? 'F Y' : 'M j, Y');
            $totals[] = round($buckets[$key] ?? 0, 2);
            $monthly ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        return [
            'labels' => $labels, 'full_labels' => $fullLabels, 'totals' => $totals,
            'sum' => round(array_sum($totals), 2), 'period' => $period,
            'period_label' => match ($period) {
                'month' => 'This month', 'year' => 'This year', 'custom' => 'Custom dates', default => 'Last 7 days',
            },
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'range_label' => $from->format('M j, Y').' – '.$to->format('M j, Y'),
            'grouping' => $monthly ? 'monthly' : 'daily',
        ];
    }
}
