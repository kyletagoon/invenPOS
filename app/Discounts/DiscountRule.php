<?php

namespace App\Discounts;

interface DiscountRule
{
    /** Returns the discount amount (not the new price) for the given amount. */
    public function calculate(float $amount): float;
}