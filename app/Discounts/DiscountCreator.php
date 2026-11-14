<?php

namespace App\Discounts;

/** Creator: the shared calculation delegates product creation to subclasses. */
abstract class DiscountCreator
{
    abstract public function type(): string;

    /** Factory Method: subclasses select the concrete DiscountRule product. */
    abstract public function create(float $value): DiscountRule;

    final public function discountFor(float $value, float $amount): float
    {
        return $this->create($value)->calculate($amount);
    }
}
