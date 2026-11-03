<?php

namespace App\Services;

use App\Models\CashOpening;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Remittance;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CashService
{
    /** Cash payments on completed sales (GCash, Maya and card are not in the drawer). */
    public function cashSales(Carbon $from, Carbon $to): float
    {
        return (float) Payment::join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->where('payments.m_payment', 'cash')
            ->whereBetween('sales.created_at', [$from, $to])
            ->sum('payments.amount');
    }

    public function expenses(Carbon $day): float
    {
        return (float) Expense::whereDate('expense_date', $day->toDateString())->sum('amount');
    }

    public function remitted(Carbon $from, Carbon $to): float
    {
        return (float) Remittance::whereBetween('remitted_at', [$from, $to])->sum('amount');
    }

    public function opening(Carbon $day): ?CashOpening
    {
        return CashOpening::with('user')->where('business_date', $day->toDateString())->first();
    }

    /** What the drawer should start the day with: the cash on hand of the last recorded day. Null on the very first day. */
    public function expectedOpening(Carbon $day): ?float
    {
        $prev = CashOpening::where('business_date', '<', $day->toDateString())
            ->orderByDesc('business_date')
            ->first();

        if (! $prev) {
            return null;
        }

        return $this->figures(Carbon::parse($prev->business_date), $prev)['on_hand'];
    }

    /** All the cash numbers for one day. */
    public function figures(Carbon $day, ?CashOpening $row = null): array
    {
        $day  = Carbon::parse($day)->startOfDay();
        $row  = $row ?? $this->opening($day);
        $from = $day->copy()->startOfDay();
        $to   = $day->copy()->endOfDay();

        $opening = $row ? (float) $row->opening_amount : (float) ($this->expectedOpening($day) ?? 0);

        return $this->build(
            $day,
            $row,
            $opening,
            $this->cashSales($from, $to),
            $this->expenses($day),
            $this->remitted($from, $to),
        );
    }

    /** One line per recorded day in the range, newest first. Three queries in total, not three per day. */
    public function daysBetween(Carbon $from, Carbon $to, int $limit = 31): Collection
    {
        $rows = CashOpening::with('user')
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('business_date')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $dates = $rows->map(fn (CashOpening $r) => Carbon::parse($r->business_date)->toDateString());
        $first = Carbon::parse($dates->min())->startOfDay();
        $last  = Carbon::parse($dates->max())->endOfDay();

        $sales = Payment::join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->where('payments.m_payment', 'cash')
            ->whereBetween('sales.created_at', [$first, $last])
            ->toBase()
            ->selectRaw('DATE(sales.created_at) as d, SUM(payments.amount) as t')
            ->groupBy('d')
            ->pluck('t', 'd');

        $expenses = Expense::whereBetween('expense_date', [$first->toDateString(), $last->toDateString()])
            ->toBase()
            ->selectRaw('DATE(expense_date) as d, SUM(amount) as t')
            ->groupBy('d')
            ->pluck('t', 'd');

        $remitted = Remittance::whereBetween('remitted_at', [$first, $last])
            ->toBase()
            ->selectRaw('DATE(remitted_at) as d, SUM(amount) as t')
            ->groupBy('d')
            ->pluck('t', 'd');

        return $rows->map(function (CashOpening $row) use ($sales, $expenses, $remitted) {
            $day = Carbon::parse($row->business_date)->startOfDay();
            $key = $day->toDateString();

            return $this->build(
                $day,
                $row,
                (float) $row->opening_amount,
                (float) ($sales[$key] ?? 0),
                (float) ($expenses[$key] ?? 0),
                (float) ($remitted[$key] ?? 0),
            );
        });
    }

    private function build(Carbon $day, ?CashOpening $row, float $opening, float $sales, float $expenses, float $remitted): array
    {
        $expected = $row && $row->expected_amount !== null ? (float) $row->expected_amount : null;

        return [
            'date'       => $day,
            'has_row'    => (bool) $row,
            'opening'    => round($opening, 2),
            'expected'   => $expected,
            'difference' => $expected !== null ? round($opening - $expected, 2) : null,
            'sales'      => round($sales, 2),
            'expenses'   => round($expenses, 2),
            'remitted'   => round($remitted, 2),
            'on_hand'    => round($opening + $sales - $expenses - $remitted, 2),
            'user'       => $row?->user?->name,
            'note'       => $row?->note,
        ];
    }
}