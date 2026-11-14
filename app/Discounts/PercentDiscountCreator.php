<?php

namespace App\Discounts;

class PercentDiscountCreator extends DiscountCreator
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
