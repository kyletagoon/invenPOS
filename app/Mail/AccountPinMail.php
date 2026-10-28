<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountPinMail extends Mailable
{
    public function __construct(
        public string $name,
        public string $username,
        public string $pin,
        public string $roleLabel,
        public bool $isReset = false,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->isReset ? 'Your new PIN' : 'Your account is ready';

        return new Envelope(subject: $subject . ' - ' . config('store.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-pin');
    }
}