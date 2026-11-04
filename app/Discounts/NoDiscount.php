<?php

namespace App\Discounts;

class NoDiscount extends BoundedDiscount
{
    protected function rawAmount(float $amount): float
    {
        return 0.0;
    }
}
