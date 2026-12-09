<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Product;
use App\Pricing\EventPriceCalculator;
use Illuminate\Support\Collection;

class PricingService
{
    public function __construct(private EventPriceCalculator $prices) {}

    /** Events that are on and inside their dates today. */
    public function running(bool $withRelations = true): Collection
    {
        $events = Event::query()
            ->when($withRelations, fn ($query) => $query->with(['categories', 'products']))
            ->whereNull('archived_at')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderBy('id')
            ->get();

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
            $price = $this->prices->price($event->price_type, $regular, (float) $event->value);
            if ($price < $best) {
                $best = $price;
                $name = $event->name;
            }
        }

        return ['price' => round($best, 2), 'regular' => $regular, 'event' => $name];
    }

    /** product id => event price and name, for every product that has an event price now. Used by POS. */
    public function priceMap(?iterable $products = null): array
    {
        $events = $this->running();
        if ($events->isEmpty()) {
            return [];
        }

        $map = [];
        foreach ($products ?? Product::all() as $product) {
            $e = $this->effective($product, $events);
            if ($e['event']) {
                $map[$product->id] = ['price' => $e['price'], 'event' => $e['event']];
            }
        }

        return $map;
    }
}
