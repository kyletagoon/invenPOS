<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\StockAlertService;

class ProductStockObserver
{
    public function __construct(private StockAlertService $alerts)
    {
    }

    /** Runs whenever a product is saved, including stock going down after a sale. */
    public function updated(Product $product): void
    {
        if (! $product->wasChanged('p_quantity')) {
            return;
        }

        $this->alerts->check(
            $product,
            (int) $product->getOriginal('p_quantity'),
            (int) $product->p_quantity,
        );
    }
}