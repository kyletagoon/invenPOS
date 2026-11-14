<?php

namespace App\Discounts;

/** Selects a registered creator; it does not construct concrete discount products. */
class DiscountFactory
{
    /** @param iterable<DiscountCreator> $creators */
    public function __construct(private iterable $creators, private DiscountCreator $fallback) {}

    /** Retained for callers that need the rule object itself. */
    public function make(?string $type, float $value = 0): DiscountRule
    {
        return $this->creatorFor($type)->create($value);
    }

    public function discountFor(?string $type, float $value, float $amount): float
    {
        return $this->creatorFor($type)->discountFor($value, $amount);
    }

    private function creatorFor(?string $type): DiscountCreator
    {
        foreach ($this->creators as $creator) {
            if ($creator->type() === $type) {
                return $creator;
            }
        }

        return $this->fallback;
    }
}
