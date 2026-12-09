<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    public $timestamps = false;

    protected $fillable = ['category_name'];

    protected $casts = ['archived_at' => 'datetime'];

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /** Must be called inside the transaction assigning the category. */
    public static function ensureCurrent(array $ids, string $field = 'category_id'): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (! $ids) {
            return;
        }
        $categories = self::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($categories->count() !== count($ids) || $categories->contains(fn ($c) => $c->archived_at !== null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => 'Choose a current category or restore the archived category first.',
            ]);
        }
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
