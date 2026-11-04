<?php

namespace App\Discounts;

/**
 * Keeps the DiscountRule contract in ONE place.
 * A new discount type only says how much it wants to take off (rawAmount);
 * it can never return a negative discount or more than the price, so it is
 * always safe to use wherever a DiscountRule is expected (Liskov).
 */
abstract class BoundedDiscount implements DiscountRule
{
    /** How much this discount wants to take off. May be too big or too small; calculate() fixes that. */
    abstract protected function rawAmount(float $amount): float;

    final public function calculate(float $amount): float
    {
        $amount = max($amount, 0);

        return round(min(max($this->rawAmount($amount), 0), $amount), 2);
    }
}
