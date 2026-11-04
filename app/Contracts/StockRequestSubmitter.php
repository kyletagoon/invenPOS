<?php

namespace App\Contracts;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;

/** For anyone who may ASK for a stock change (employees). Nothing changes until an admin approves. */
interface StockRequestSubmitter
{
    public function submit(Product $product, User $by, int $delta, ?string $reason = null): StockRequest;
}
