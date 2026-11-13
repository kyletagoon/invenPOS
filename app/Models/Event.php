<?php

namespace App\Models;

use App\Support\CategoryTree;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Event extends Model
{
    private ?CategoryTree $categoryTree = null;

    public function useCategoryTree(CategoryTree $tree): void
    {
        $this->categoryTree = $tree;
    }

    protected $fillable = ['name', 'price_type', 'value', 'scope', 'starts_on', 'ends_on', 'is_active'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'event_category');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'event_product');
    }

    /** Running, Scheduled, Ended or Off */
    public function status(): string
    {
        if (! $this->is_active) {
            return 'Off';
        }

        $today = today();
        if ($this->starts_on && Carbon::parse($this->starts_on)->gt($today)) {
            return 'Scheduled';
        }
        if ($this->ends_on && Carbon::parse($this->ends_on)->lt($today)) {
            return 'Ended';
        }

        return 'Running';
    }

    /** Does this event cover the product? (categories and products must be loaded) */
    public function appliesTo(Product $product): bool
    {
        if ($this->scope === 'category_tree') {
            $this->categoryTree ??= new CategoryTree(Category::all(['id', 'parent_id', 'category_name']));

            return $this->categoryTree->includes($this->categories->modelKeys(), $product->category_id);
        }

        // Preserve the exact category coverage of previously saved events.
        $inCategory = $this->categories->contains('id', $product->category_id);

        return match ($this->scope) {
            'all' => true,
            'categories' => $inCategory,
            'items' => $this->products->contains('id', $product->id),
            'selected' => $inCategory || $this->products->contains('id', $product->id),
            default => false,
        };
    }

    /** The price after the event. It never goes above the normal price. */
    public function priceFor(float $regular): float
    {
        $value = (float) $this->value;

        $price = $this->price_type === 'percent_off'
            ? round($regular * (1 - $value / 100), 2)
            : $value;

        return round(min($regular, max($price, 0)), 2);
    }

    public function plainValue(): string
    {
        return rtrim(rtrim(number_format((float) $this->value, 2, '.', ''), '0'), '.');
    }

    /** "Every item ₱99" or "20% off" */
    public function whatLabel(): string
    {
        return $this->price_type === 'percent_off'
            ? $this->plainValue().'% off'
            : 'Every item ₱'.$this->plainValue();
    }
}
