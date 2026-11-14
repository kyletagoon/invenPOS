<?php

namespace App\Discounts;

class FixedDiscountCreator extends DiscountCreator
{
    public function type(): string
    {
        return 'fixed';
    }

    public function create(float $value): DiscountRule
    {
        return new FixedDiscount($value);
    }
}
