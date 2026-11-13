<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Exchange extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['sale_id', 'exchange_sale_id', 'user_id', 'reason', 'client_uuid', 'return_credit', 'replacement_total', 'top_up_amount', 'amount_received', 'change_amount', 'cost_adjustment'];

    public function replacements(): HasMany
    {
        return $this->hasMany(ExchangeReplacement::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function exchangeSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'exchange_sale_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function givenMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** New exchanges use an exact foreign key; legacy records use a bounded fallback. */
    public function replacementDetails(): Collection
    {
        $given = $this->relationLoaded('givenMovements') ? $this->givenMovements : $this->givenMovements()->with('product')->get();
        if ($given->isNotEmpty()) {
            return $given;
        }
        $next = self::where('sale_id', $this->sale_id)->where('id', '>', $this->id)->orderBy('id')->first();

        return StockMovement::with('product')->whereNull('exchange_id')
            ->where('reference', $this->sale?->receipt_no)->where('notes', 'Exchange New Item Given')
            ->where('movement_type', 'adjustment')
            ->where('created_at', '>=', $this->created_at->copy()->subSeconds(5))
            ->when($next, fn ($q) => $q->where('created_at', '<', $next->created_at))->get();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExchangeItem::class);
    }
}
