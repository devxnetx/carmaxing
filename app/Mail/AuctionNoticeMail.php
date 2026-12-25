<?php

namespace App\Mail;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AuctionNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $user,
        public string $kind,
        public ?int $amount = null,
        public string $reason = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('messages.auction_mail_subject_'.$this->kind, [
                'vehicle' => $this->listing->composeDisplayTitle(),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auction-notice',
        );
    }
}
