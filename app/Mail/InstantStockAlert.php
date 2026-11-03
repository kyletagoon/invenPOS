<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InstantStockAlert extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param string $kind  'out' or 'low'
     * @param array  $item  name, sku, category, qty, reorder, file, url
     */
    public function __construct(public string $kind, public array $item)
    {
    }

    public function envelope(): Envelope
    {
        $subject = $this->kind === 'out'
            ? 'Out of stock: ' . $this->item['name']
            : 'Low stock: ' . $this->item['name'] . ' (only ' . $this->item['qty'] . ' left)';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.stock-alert');
    }
}