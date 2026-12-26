<?php

namespace App\Mail;

use App\Models\Listing;
use App\Models\User;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ListingInquiryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $buyer,
        public string $inquiryMessage,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->buyer->email, $this->buyer->name)],
            subject: __('emails.inquiry.subject', ['vehicle' => $this->listing->composeDisplayTitle()]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.listing-inquiry', with: [
            'car' => EmailCar::from($this->listing),
        ]);
    }
}
