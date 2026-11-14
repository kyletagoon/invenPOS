<?php

namespace App\Contracts;

/** Delivers a prepared stock alert; policy and transaction timing belong to the caller. */
interface StockAlertDelivery
{
    public function send(string $kind, array $item): void;
}
