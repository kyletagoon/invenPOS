<?php

namespace App\Discounts;

class PercentDiscountCreator implements DiscountCreator
{
    public function type(): string
    {
        return 'percent';
    }

    public function create(float $value): DiscountRule
    {
        return new PercentDiscount($value);
    }
}
