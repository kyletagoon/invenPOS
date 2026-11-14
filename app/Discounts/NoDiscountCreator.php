<?php

namespace App\Discounts;

class NoDiscountCreator extends DiscountCreator
{
    public function type(): string
    {
        return 'none';
    }

    public function create(float $value): DiscountRule
    {
        return new NoDiscount;
    }
}
