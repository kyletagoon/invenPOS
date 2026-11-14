<?php

namespace App\Contracts;

use App\Events\StockThresholdReached;

interface StockAlertSubject
{
    public function attach(StockAlertObserver $observer): void;

    public function detach(StockAlertObserver $observer): void;

    public function notify(StockThresholdReached $event): void;
}
