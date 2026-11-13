<?php

namespace App\Repositories;

use App\Contracts\PaymentReferenceRepository;
use App\Support\PaymentReference;
use Illuminate\Support\Facades\DB;

/** The only place that knows how payment references are stored. */
class EloquentPaymentReferenceRepository implements PaymentReferenceRepository
{
    public function receiptUsing(string $method, string $reference): ?string
    {
        $legacy = "REPLACE(UPPER(payments.reference_no), '·', '|')";
        foreach ([' ', '-', '.', '_', '/'] as $separator) {
            $legacy = "REPLACE({$legacy}, '{$separator}', '')";
        }
        $receipt = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('payments.m_payment', $method)
            ->where(fn ($query) => $query->where('payments.reference_key', PaymentReference::key($method, $reference))
                ->orWhere(fn ($old) => $old->whereNull('payments.reference_key')
                    ->whereRaw($legacy.' = ?', [PaymentReference::canonical($method, $reference)])))
            ->value('sales.receipt_no');

        return $receipt ?: null;
    }
}
