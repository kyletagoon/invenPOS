<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    protected $fillable = [
        'sku', 'barcode', 'p_name', 'category_id', 'unit',
        'cost_price', 'selling_price', 'p_quantity', 'reorder_level', 'is_active',
        'description', 'image_path',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Product $product) {
            if (blank($product->sku)) {
                $prefix = 'THR-';
                if ($product->category_id && $product->category) {
                    $cleanCatName = preg_replace('/[^A-Za-z]/', '', $product->category->category_name);
                    if (strlen($cleanCatName) >= 3) {
                        $prefix = strtoupper(substr($cleanCatName, 0, 3)).'-';
                    }
                }
                $product->sku = $prefix.str_pad($product->id, 4, '0', STR_PAD_LEFT);
                if (blank($product->barcode)) {
                    $product->barcode = $product->sku;
                }
                $product->saveQuietly();
            }
        });

    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->image_path
                ? asset((str_starts_with($this->image_path, 'presentation/') ? 'images/' : 'storage/').$this->image_path)
                : null
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, function (Builder $q) use ($term) {
            $q->where(function (Builder $q) use ($term) {
                $q->where('p_name', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%")
                    ->orWhere('barcode', 'like', "%{$term}%");
            });
        });
    }

    public function scopeInCategory(Builder $query, ?int $categoryId): Builder
    {
        return $query->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId));
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->current()->where('is_active', true);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->available()->whereColumn('p_quantity', '<=', 'reorder_level');
    }
}
