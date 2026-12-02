<?php

namespace App\Services;

use App\Models\Exchange;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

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
        // One query for the sales totals
        $s = $this->completed($from, $to)->toBase()
            ->selectRaw('COALESCE(SUM(sales.total), 0) as total,
                         COALESCE(SUM(sales.vat_amount), 0) as vat,
                         COALESCE(SUM(sales.discount), 0) as discount,
                         COUNT(*) as n')
            ->first();

        // One query for the item totals (cost price saved at the time of sale)
        $i = $this->items($from, $to)->toBase()
            ->selectRaw('COALESCE(SUM(sale_items.unit_cost * sale_items.quantity), 0) as cost,
                         COALESCE(SUM(sale_items.discount), 0) as disc,
                         COALESCE(SUM(sale_items.quantity), 0) as units')
            ->first();

        $expenses = (float) Expense::active()->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');

        $exchanges = Exchange::whereBetween('created_at', [$from, $to])->selectRaw('COALESCE(SUM(top_up_amount),0) as topups, COALESCE(SUM(cost_adjustment),0) as cost, COUNT(*) as n')->first();
        $total = round((float) $s->total + (float) $exchanges->topups, 2);
        $vat = (float) $s->vat;
        $cost = round((float) $i->cost + (float) $exchanges->cost, 2);

        $grossProfit = round(($total - $vat) - $cost, 2);

        return [
            'exchange_topups' => (float) $exchanges->topups,
            'exchange_cost_adjustment' => (float) $exchanges->cost,
            'exchange_count' => (int) $exchanges->n,
            'total' => $total,
            'transactions' => (int) $s->n,
            'discounts' => (float) $s->discount + (float) $i->disc,
            'units' => (int) $i->units,
            'vat' => $vat,
            'cost' => $cost,
            'gross_profit' => $grossProfit,
            'expenses' => $expenses,
            'net_profit' => round($grossProfit - $expenses, 2),
        ];
    }

    public function dailySales(Carbon $from, Carbon $to)
    {
        $rows = $this->completed($from, $to)
            ->selectRaw('DATE(sales.created_at) as day, COUNT(*) as transactions, SUM(sales.total) as total')
            ->groupBy('day')
            ->orderByDesc('day')
            ->get()->keyBy('day');
        foreach (Exchange::whereBetween('created_at', [$from, $to])->where('top_up_amount', '>', 0)->selectRaw('DATE(created_at) as day, SUM(top_up_amount) as total')->groupBy('day')->get() as $exchange) {
            $row = $rows->get($exchange->day) ?? (object) ['day' => $exchange->day, 'transactions' => 0, 'total' => 0];
            $row->total = round((float) $row->total + (float) $exchange->total, 2);
            $rows->put($exchange->day, $row);
        }

        return $rows->sortByDesc('day')->values();
    }

    public function byStaff(Carbon $from, Carbon $to)
    {
        $rows = $this->completed($from, $to)
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw('users.id as user_id, users.name as staff, COUNT(*) as transactions, SUM(sales.total) as total')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get()->keyBy('user_id');
        foreach (Exchange::join('users', 'users.id', '=', 'exchanges.user_id')->whereBetween('exchanges.created_at', [$from, $to])->where('top_up_amount', '>', 0)->selectRaw('users.id as user_id, users.name as staff, SUM(top_up_amount) as total')->groupBy('users.id', 'users.name')->get() as $exchange) {
            $row = $rows->get($exchange->user_id) ?? (object) ['user_id' => $exchange->user_id, 'staff' => $exchange->staff, 'transactions' => 0, 'total' => 0];
            $row->total = round((float) $row->total + (float) $exchange->total, 2);
            $rows->put($exchange->user_id, $row);
        }

        return $rows->sortByDesc('total')->values();
    }

    public function paymentTotals(Carbon $from, Carbon $to)
    {
        return app(PaymentLedger::class)->query($from, $to)
            ->selectRaw('payments.m_payment as method, SUM(payments.amount) as total')
            ->groupBy('payments.m_payment')
            ->orderByDesc('total')
            ->get();
    }

    /** Most bought items. */
    public function topProducts(Carbon $from, Carbon $to, int $limit = 10)
    {
        return $this->items($from, $to)
            ->selectRaw('sale_items.p_name as name, SUM(sale_items.quantity) as units, SUM(sale_items.line_total) as revenue')
            ->groupBy('sale_items.p_name')
            ->orderByDesc('units')
            ->limit($limit)
            ->get();
    }

    /** Most bought categories. */
    public function topCategories(Carbon $from, Carbon $to, int $limit = 5)
    {
        return $this->items($from, $to)
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw("COALESCE(categories.category_name, 'Uncategorized') as name, SUM(sale_items.quantity) as units, SUM(sale_items.line_total) as revenue")
            ->groupBy(DB::raw("COALESCE(categories.category_name, 'Uncategorized')"))
            ->orderByDesc('units')
            ->limit($limit)
            ->get();
    }

    /** Expenses in the range, newest first. */
    public function expenseList(Carbon $from, Carbon $to, int $limit = 10)
    {
        return Expense::active()->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** Totals per day for the last N days, with zero-sale days filled in (for the chart). */
    public function lastDays(int $days = 7): array
    {
        $to = now()->endOfDay();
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
