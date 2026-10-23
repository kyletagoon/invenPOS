<?php

namespace App\Discounts;

class FixedDiscount implements DiscountRule
{
    public function __construct(private float $value) {}

    public function calculate(float $amount): float
    {
        // Never discount more than the amount itself.
        return round(min(max($this->value, 0), $amount), 2);
    }
}