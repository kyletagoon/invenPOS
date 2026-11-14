<?php

namespace App\Events;

/** An immutable snapshot of one committed stock-threshold transition. */
readonly class StockThresholdReached
{
    public function __construct(
        public int $productId,
        public string $kind,
        public int $oldQuantity,
        public int $newQuantity,
        public array $item,
    ) {}
}
