<?php

namespace App\Contracts;

use App\Models\Product;
use App\Models\User;

/** For code that changes stock right away (admins and approved requests). */
interface StockAdjuster
{
    public function applyDirect(Product $product, User $by, int $delta, ?string $note = null, ?string $reference = null): void;
}
