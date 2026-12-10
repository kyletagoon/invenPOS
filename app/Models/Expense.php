<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Expense extends Model
{
    protected $table = 'expense';

    const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'beneficiary_id', 'description', 'expense_category', 'amount', 'expense_date',
    ];

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    /** Saved as a plain date (2026-10-29), read back as a Carbon date for the views. */
    protected function expenseDate(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Carbon::parse($value) : null,
            set: fn ($value) => Carbon::parse($value)->toDateString(),
        );
    }

    /** Who recorded it. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenseRequest(): HasOne
    {
        return $this->hasOne(ExpenseRequest::class);
    }

    /** Who it was for (staff or admin). Empty means the store in general. */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_id');
    }
}
