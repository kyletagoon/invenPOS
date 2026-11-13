<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    // Since your database only tracks created_at and not updated_at
    public $timestamps = false; 

    protected $fillable = [
        'category_name',
        'parent_id',
    ];

    // A category belongs to a parent (e.g., "Jeans" belongs to "Bottoms")
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    // A category has many subcategories (e.g., "Bottoms" has "Jeans" and "Shorts")
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    // THIS IS THE MISSING PIECE: A category has many products
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}