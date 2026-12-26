<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Services\Emails\StopLink;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MarketingEmail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    /** @param  ?string  $offerTo  The address that gets an offer and may refuse more of them. Null for a personal letter. */
    public function __construct(
        public string $title,
        public string $messageHtml,
        public string $replyToAddress,
        ?string $offerTo = null,
    ) {
        $this->stopUrl = $offerTo === null ? null : StopLink::forAddress($offerTo);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
            replyTo: $this->replyToAddress !== '' ? [$this->replyToAddress] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.marketing-email');
    }
}
