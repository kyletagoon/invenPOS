<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\StockAlertService;

class ProductStockObserver
{
    public function __construct(private StockAlertService $alerts) {}

    public function updated(Product $product): void
    {
        if ($product->wasChanged('p_quantity')) {
            $this->alerts->check($product, (int) $product->getOriginal('p_quantity'), (int) $product->p_quantity);
        }
    }
}
