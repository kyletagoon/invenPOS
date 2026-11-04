<?php

namespace App\Discounts;

class FixedDiscount extends BoundedDiscount
{
    public function __construct(private float $value) {}

    protected function rawAmount(float $amount): float
    {
        return $this->value;
    }
}
