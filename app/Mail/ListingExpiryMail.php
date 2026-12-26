<?php

namespace App\Mail;

use App\Models\Listing;
use App\Models\User;
use App\Support\EmailCar;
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
        return new Envelope(subject: __('emails.expiry.subject', ['vehicle' => $this->listing->composeDisplayTitle(), 'date' => $this->date()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.listing-expiry', with: [
            'car' => EmailCar::from($this->listing),
            'date' => $this->date(),
        ]);
    }

    private function date(): string
    {
        return (string) EmailCar::time($this->listing->expires_at, 'd.m.Y');
    }
}
