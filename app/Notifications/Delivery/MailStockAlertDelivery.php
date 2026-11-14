<?php

namespace App\Notifications\Delivery;

use App\Contracts\StockAlertDelivery;
use App\Mail\InstantStockAlert;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class MailStockAlertDelivery implements StockAlertDelivery
{
    public function send(string $kind, array $item): void
    {
        $to = User::role('admin')
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->pluck('email')
            ->all();

        if ($to) {
            Mail::to($to)->send(new InstantStockAlert($kind, $item));
        }
    }
}
