<?php

namespace App\Discounts;

class DiscountFactory
{
    /** @param iterable<DiscountCreator> $creators */
    public function __construct(private iterable $creators) {}

    public function make(?string $type, float $value = 0): DiscountRule
    {
        foreach ($this->creators as $creator) {
            if ($creator->type() === $type) {
                return $creator->create($value);
            }
        }

        // Preserve the safe existing behavior for absent/unsupported types.
        return new NoDiscount;
    }
}
