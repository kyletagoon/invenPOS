<?php

namespace App\Discounts;

/**
 * CONTRACT every discount must keep (so any discount can replace any other):
 *   0 <= calculate($amount) <= $amount, rounded to 2 decimals.
 * Returns the discount amount (not the new price).
 */
interface DiscountRule
{
    public function calculate(float $amount): float;
}
