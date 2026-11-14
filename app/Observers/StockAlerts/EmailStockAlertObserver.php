<?php

namespace App\Observers\StockAlerts;

use App\Contracts\StockAlertDelivery;
use App\Contracts\StockAlertObserver;
use App\Events\StockThresholdReached;

class EmailStockAlertObserver implements StockAlertObserver
{
    public function __construct(private StockAlertDelivery $delivery) {}

    public function update(StockThresholdReached $event): void
    {
        $this->delivery->send($event->kind, $event->item);
    }
}
