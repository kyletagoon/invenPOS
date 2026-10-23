<?php

namespace App\Discounts;

class PercentDiscount implements DiscountRule
{
    public function __construct(private float $percent) {}

    public function calculate(float $amount): float
    {
        $percent = min(max($this->percent, 0), 100);

        return round($amount * $percent / 100, 2);
    }
}