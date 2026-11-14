<?php

namespace App\Contracts;

use App\Events\StockThresholdReached;

interface StockAlertObserver
{
    public function update(StockThresholdReached $event): void;
}
