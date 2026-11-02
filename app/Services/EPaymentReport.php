<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EPaymentReport
{
    /** Every non-cash payment on completed sales in the range, newest first. */
    public function rows(Carbon $from, Carbon $to): Collection
    {
        return DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->leftJoin('users', 'users.id', '=', 'sales.user_id')
            ->where('sales.status', 'completed')
            ->whereRaw('LOWER(payments.m_payment) <> ?', ['cash'])
            ->whereBetween('sales.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderByDesc('sales.created_at')
            ->get([
                'sales.receipt_no',
                'sales.created_at',
                'payments.m_payment as method',
                'payments.reference_no',
                'payments.amount',
                'users.name as cashier',
            ]);
    }
}