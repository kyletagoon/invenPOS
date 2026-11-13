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
        return app(PaymentLedger::class)->query($from->copy()->startOfDay(), $to->copy()->endOfDay())
            ->leftJoin('users', 'users.id', '=', DB::raw(PaymentLedger::USER))
            ->whereRaw('LOWER(payments.m_payment) <> ?', ['cash'])
            ->orderByDesc(DB::raw(PaymentLedger::TIME))
            ->get([
                DB::raw('COALESCE(sales.receipt_no,original_sales.receipt_no) as receipt_no'),
                DB::raw(PaymentLedger::TIME.' as created_at'),
                'payments.exchange_id',
                'payments.m_payment as method',
                'payments.reference_no',
                'payments.amount',
                'users.name as cashier',
            ]);
    }
}
