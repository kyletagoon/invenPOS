<?php

namespace App\Observers\StockAlerts;

use App\Contracts\StockAlertObserver;
use App\Events\StockThresholdReached;
use Psr\Log\LoggerInterface;

class LogStockAlertObserver implements StockAlertObserver
{
    public function __construct(private LoggerInterface $logger) {}

    public function update(StockThresholdReached $event): void
    {
        $this->logger->info('Stock threshold crossed', [
            'product_id' => $event->productId,
            'sku' => $event->item['sku'],
            'kind' => $event->kind,
            'old_quantity' => $event->oldQuantity,
            'new_quantity' => $event->newQuantity,
        ]);
    }
}
