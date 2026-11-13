<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['sale_id', 'exchange_id', 'm_payment', 'amount', 'reference_no', 'receipt_evidence_id', 'reference_key', 'receipt_image_hash', 'manually_verified_by', 'manually_verified_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'manually_verified_at' => 'datetime'];
    }

    public function receiptEvidence(): BelongsTo
    {
        return $this->belongsTo(PaymentEvidence::class, 'receipt_evidence_id');
    }

    public function exchange(): BelongsTo
    {
        return $this->belongsTo(Exchange::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
