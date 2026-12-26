<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\Listing;
use App\Models\User;
use App\Services\Emails\EmailPreferences;
use App\Services\Emails\StopLink;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class QuietListingMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $user,
    ) {
        $this->stopUrl = StopLink::forUser($user, EmailPreferences::LISTING_TIPS);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.quiet.subject', ['vehicle' => $this->listing->composeDisplayTitle()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.listing-quiet', with: [
            'car' => EmailCar::from($this->listing),
        ]);
    }
}
