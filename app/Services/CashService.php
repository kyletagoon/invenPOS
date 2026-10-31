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
        return CashOpening::where('business_date', $day->toDateString())->first();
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

        $opening  = $row ? (float) $row->opening_amount : (float) ($this->expectedOpening($day) ?? 0);
        $sales    = $this->cashSales($from, $to);
        $expenses = $this->expenses($day);
        $remitted = $this->remitted($from, $to);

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

    /** One line per recorded day in the range, newest first. */
    public function daysBetween(Carbon $from, Carbon $to, int $limit = 31): Collection
    {
        return CashOpening::with('user')
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('business_date')
            ->limit($limit)
            ->get()
            ->map(fn (CashOpening $row) => $this->figures(Carbon::parse($row->business_date), $row));
    }
}