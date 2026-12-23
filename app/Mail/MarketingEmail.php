<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MarketingEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public string $messageHtml,
        public string $replyToAddress,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
            replyTo: $this->replyToAddress !== '' ? [$this->replyToAddress] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.marketing-email',
        );
    }
}
