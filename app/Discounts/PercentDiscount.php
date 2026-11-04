<?php

namespace App\Discounts;

class PercentDiscount extends BoundedDiscount
{
    public function __construct(private float $percent) {}

    protected function rawAmount(float $amount): float
    {
        $percent = min(max($this->percent, 0), 100);

        return $amount * $percent / 100;
    }
}
