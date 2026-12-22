<?php

namespace App\Mail;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ListingExpiryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $user,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('messages.expiry_mail_subject', [
                'vehicle' => $this->listing->composeDisplayTitle(),
                'date' => $this->listing->expires_at?->timezone('Europe/Sofia')->format('d.m.Y') ?? '',
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.listing-expiry',
        );
    }
}
