<?php

namespace App\Pricing;

/** Supplies a raw candidate price; the calculator applies the shared bounds. */
interface EventPriceRule
{
    public function type(): string;

    public function price(float $regular, float $value): float;
}
