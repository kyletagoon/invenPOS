<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ReportService
{
    private function completed(Carbon $from, Carbon $to)
    {
        return Sale::where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$from, $to]);
    }

    private function items(Carbon $from, Carbon $to)
    {
        return SaleItem::join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$from, $to]);
    }

    public function summary(Carbon $from, Carbon $to): array
    {
        $sales = $this->completed($from, $to);

        return [
            'total'        => (float) (clone $sales)->sum('sales.total'),
            'transactions' => (clone $sales)->count(),
            'discounts'    => (float) (clone $sales)->sum('sales.discount')
                              + (float) $this->items($from, $to)->sum('sale_items.discount'),
            'units'        => (int) $this->items($from, $to)->sum('sale_items.quantity'),
        ];
    }

    public function dailySales(Carbon $from, Carbon $to)
    {
        return $this->completed($from, $to)
            ->selectRaw('DATE(sales.created_at) as day, COUNT(*) as transactions, SUM(sales.total) as total')
            ->groupBy('day')
            ->orderByDesc('day')
            ->get();
    }

    public function byStaff(Carbon $from, Carbon $to)
    {
        return $this->completed($from, $to)
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw('users.name as staff, COUNT(*) as transactions, SUM(sales.total) as total')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get();
    }

    public function paymentTotals(Carbon $from, Carbon $to)
    {
        return Payment::join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$from, $to])
            ->selectRaw('payments.m_payment as method, SUM(payments.amount) as total')
            ->groupBy('payments.m_payment')
            ->orderByDesc('total')
            ->get();
    }

    public function topProducts(Carbon $from, Carbon $to, int $limit = 5)
    {
        return $this->items($from, $to)
            ->selectRaw('sale_items.p_name as name, SUM(sale_items.quantity) as units, SUM(sale_items.line_total) as revenue')
            ->groupBy('sale_items.p_name')
            ->orderByDesc('units')
            ->limit($limit)
            ->get();
    }

    /** Totals per day for the last N days, with zero-sale days filled in (for the chart). */
    public function lastDays(int $days = 7): array
    {
        $to   = now()->endOfDay();
        $from = now()->subDays($days - 1)->startOfDay();
        $rows = $this->dailySales($from, $to)->keyBy('day');

        $labels = [];
        $totals = [];
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $date) {
            $labels[] = $date->format('D');
            $totals[] = (float) ($rows->get($date->format('Y-m-d'))?->total ?? 0);
        }

        return ['labels' => $labels, 'totals' => $totals, 'sum' => array_sum($totals)];
    }
}