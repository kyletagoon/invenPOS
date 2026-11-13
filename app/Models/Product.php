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
                        $prefix = strtoupper(substr($cleanCatName, 0, 3)) . '-';
                    }
                }
                $product->sku = $prefix . str_pad($product->id, 4, '0', STR_PAD_LEFT);
                if (blank($product->barcode)) {
                    $product->barcode = $product->sku;
                }
                $product->saveQuietly();
            }
        });

        static::updating(function (Product $product) {
            if ($product->isDirty('category_id')) {
                $prefix = 'THR-';
                if ($product->category_id && $product->category) {
                    $cleanCatName = preg_replace('/[^A-Za-z]/', '', $product->category->category_name);
                    if (strlen($cleanCatName) >= 3) {
                        $prefix = strtoupper(substr($cleanCatName, 0, 3)) . '-';
                    }
                }

                $oldSku = $product->getOriginal('sku');
                if (preg_match('/-(\d+)$/', $oldSku, $matches)) {
                    $numbers = $matches[1];
                } else {
                    $numbers = str_pad($product->id, 4, '0', STR_PAD_LEFT);
                }

                $product->sku = $prefix . $numbers;

                if ($product->getOriginal('barcode') === $oldSku) {
                    $product->barcode = $product->sku;
                }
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