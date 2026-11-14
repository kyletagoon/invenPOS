<?php

namespace App\Discounts;

class DiscountFactory
{
    public function make(?string $type, float $value = 0): DiscountRule
    {
        return match ($type) {
            'fixed'   => new FixedDiscount($value),
            'percent' => new PercentDiscount($value),
            default   => new NoDiscount(),
        };
    }
}