<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'product_id', 'requested_by', 'quantity_change', 'reason',
        'status', 'reviewed_by', 'reviewed_at', 'review_note', 'is_new_product',
    ];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'is_new_product' => 'boolean'];
    }

    public static function productNeedsApproval(int $productId): bool
    {
        return static::where('product_id', $productId)
            ->where('is_new_product', true)
            ->where('status', '!=', self::APPROVED)
            ->exists();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
