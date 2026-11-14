<?php

namespace App\Pricing;

/** Dispatches registered rules, preserving the shared rounding and price cap. */
class EventPriceCalculator
{
    /** @param iterable<EventPriceRule> $rules */
    public function __construct(private iterable $rules, private EventPriceRule $fallback) {}

    public function price(?string $type, float $regular, float $value): float
    {
        $rule = $this->fallback;
        foreach ($this->rules as $candidate) {
            if ($candidate->type() === $type) {
                $rule = $candidate;
                break;
            }
        }

        return round(min($regular, max($rule->price($regular, $value), 0)), 2);
    }
}
