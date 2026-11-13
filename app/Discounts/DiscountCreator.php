<?php

namespace App\Discounts;

/** Creates a configured discount rule for one registered type. */
interface DiscountCreator
{
    public function type(): string;

    public function create(float $value): DiscountRule;
}
