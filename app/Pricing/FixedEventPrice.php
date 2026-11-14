<?php

namespace App\Pricing;

class FixedEventPrice implements EventPriceRule
{
    public function type(): string
    {
        return 'fixed_price';
    }

    public function price(float $regular, float $value): float
    {
        return $value;
    }
}
