<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LowStockDigest extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $items,
        public int $outCount,
        public int $lowCount,
        public int $more = 0,
    ) {
    }

    public function envelope(): Envelope
    {
        $total = $this->outCount + $this->lowCount;

        return new Envelope(
            subject: 'Low stock alert: ' . $total . ($total === 1 ? ' item needs' : ' items need') . ' restocking',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.low-stock');
    }
}