<?php

namespace App\Discounts;

class NoDiscount implements DiscountRule
{
    public function calculate(float $amount): float
    {
        return 0.0;
    }
}