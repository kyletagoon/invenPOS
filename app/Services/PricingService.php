<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Support\CategoryTree;
use Illuminate\Support\Collection;

class PricingService
{
    /** Events that are on and inside their dates today. */
    public function running(): Collection
    {
        $events = Event::with(['categories', 'products'])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderBy('id')
            ->get();

        if ($events->contains('scope', 'category_tree')) {
            $tree = new CategoryTree(Category::all(['id', 'parent_id', 'category_name']));
            $events->each(fn ($event) => $event->useCategoryTree($tree));
        }

        return $events;
    }

    /** What one piece costs the customer today. The lowest event price wins. */
    public function effective(Product $product, ?Collection $events = null): array
    {
        $events ??= $this->running();

        $regular = (float) $product->selling_price;
        $best = $regular;
        $name = null;

        foreach ($events as $event) {
            if (! $event->appliesTo($product)) {
                continue;
            }
            $price = $event->priceFor($regular);
            if ($price < $best) {
                $best = $price;
                $name = $event->name;
            }
        }

        return ['price' => round($best, 2), 'regular' => $regular, 'event' => $name];
    }

    /** product id => event price and name, for every product that has an event price now. Used by POS. */
    public function priceMap(): array
    {
        $events = $this->running();
        if ($events->isEmpty()) {
            return [];
        }

        $map = [];
        foreach (Product::all() as $product) {
            $e = $this->effective($product, $events);
            if ($e['event']) {
                $map[$product->id] = ['price' => $e['price'], 'event' => $e['event']];
            }
        }

        return $map;
    }
}
