<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Sale extends Model
{
    const UPDATED_AT = null;

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ON_CREDIT = 'on_credit';

    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'receipt_no', 'client_uuid', 'user_id', 'customer_id', 'created_at',
        'subtotal', 'discount', 'total', 'status', 'void_reason',
        'vat_rate', 'vat_amount', 'cash_change',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
        ];
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** For an exchange sale: the original sale it was exchanged from. */
    public function exchangeOf(): HasOneThrough
    {
        return $this->hasOneThrough(Sale::class, Exchange::class, 'exchange_sale_id', 'id', 'id', 'sale_id');
    }
}
