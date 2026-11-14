<?php

namespace App\Pricing;

class PercentEventPrice implements EventPriceRule
{
    public function type(): string
    {
        return 'percent_off';
    }

    public function price(float $regular, float $value): float
    {
        return round($regular * (1 - $value / 100), 2);
    }
}
