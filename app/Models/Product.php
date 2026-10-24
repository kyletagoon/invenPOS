<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    protected $fillable = [
        'sku', 'barcode', 'p_name', 'category_id', 'supplier_id', 'unit',
        'cost_price', 'selling_price', 'p_quantity', 'reorder_level', 'is_active',
        'description', 'image_path',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A blank SKU becomes SC-0001, SC-0002... and the barcode defaults to the SKU.
        static::created(function (Product $product) {
            if (blank($product->sku)) {
                $product->sku = 'SC-' . str_pad($product->id, 4, '0', STR_PAD_LEFT);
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
            fn () => $this->image_path ? asset('storage/' . $this->image_path) : null
        );
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereColumn('p_quantity', '<=', 'reorder_level');
    }
}