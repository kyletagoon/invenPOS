<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Remittance extends Model
{
    protected $fillable = ['request_id', 'user_id', 'amount', 'note', 'remitted_at'];

    protected function casts(): array
    {
        return [
            'amount'      => 'decimal:2',
            'remitted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}