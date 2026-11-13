<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Sale payments and exchange top-ups share one reference registry, counted once. */
class PaymentLedger
{
    public const TIME = 'COALESCE(exchanges.created_at, sales.created_at)';

    public const USER = 'COALESCE(exchanges.user_id, sales.user_id)';

    public function query(Carbon $from, Carbon $to): Builder
    {
        return DB::table('payments')->leftJoin('sales', 'sales.id', '=', 'payments.sale_id')
            ->leftJoin('exchanges', 'exchanges.id', '=', 'payments.exchange_id')
            ->leftJoin('sales as original_sales', 'original_sales.id', '=', 'exchanges.sale_id')
            ->where(fn ($q) => $q->where('sales.status', 'completed')->orWhereNotNull('exchanges.id'))
            ->whereBetween(DB::raw(self::TIME), [$from, $to]);
    }
}
