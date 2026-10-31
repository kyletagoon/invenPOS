<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashOpening extends Model
{
    protected $fillable = ['business_date', 'expected_amount', 'opening_amount', 'note', 'user_id'];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:2',
            'opening_amount'  => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}