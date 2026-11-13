<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentEvidence extends Model
{
    protected $table = 'payment_evidence';

    public $incrementing = false;

    protected $keyType = 'string';

    const UPDATED_AT = null;

    protected $fillable = ['id', 'user_id', 'method', 'other_type', 'image_path', 'image_hash'];

    protected $hidden = ['image_path', 'image_hash'];

    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'receipt_evidence_id');
    }
}
