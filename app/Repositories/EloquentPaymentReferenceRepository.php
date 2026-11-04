<?php

namespace App\Repositories;

use App\Contracts\PaymentReferenceRepository;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

/** The only place that knows how payment references are stored. */
class EloquentPaymentReferenceRepository implements PaymentReferenceRepository
{
    public function receiptUsing(string $method, string $reference): ?string
    {
        $receipt = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->where('payments.m_payment', $method)
            ->where('payments.reference_no', $reference)
            ->value('sales.receipt_no');

        return $receipt ?: null;
    }
}
