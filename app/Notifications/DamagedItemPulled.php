<?php

namespace App\Notifications;

use App\Models\DamagedItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DamagedItemPulled extends Notification
{
    use Queueable;

    public $damagedItem;
    public $wasDeducted;

    public function __construct(DamagedItem $damagedItem, bool $wasDeducted = true)
    {
        $this->damagedItem = $damagedItem;
        $this->wasDeducted = $wasDeducted;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $productName = $this->damagedItem->product?->p_name ?? 'Unknown Product';
        $qty = $this->damagedItem->quantity;
        $reason = $this->damagedItem->reason ?: 'No cause provided';
        $userName = $this->damagedItem->user?->name ?? 'System';

        if ($this->wasDeducted) {
            $title = 'Stock Deducted (Damaged)';
            $body = "{$qty} pcs of {$productName} were deducted by {$userName}. Cause: {$reason}.";
        } else {
            $title = 'Defect Logged (No Stock Change)';
            $body = "{$qty} pcs of {$productName} were logged as defective by {$userName}. Cause: {$reason}.";
        }

        return [
            'type' => 'damaged',
            'title' => $title,
            'body' => $body,
            'url' => route('damaged.index'),
        ];
    }
}