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
use Illuminate\Support\Collection;

class NewListingsDigestMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    /** @param  Collection<int, Listing>  $listings */
    public function __construct(
        public User $user,
        public Collection $listings,
    ) {
        $this->stopUrl = StopLink::forUser($user, EmailPreferences::NEW_LISTINGS);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.new_listings.subject', ['count' => $this->listings->count()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.new-listings-digest', with: [
            'cars' => $this->listings->take(EmailCar::IN_LIST)->map(EmailCar::from(...)),
        ]);
    }
}
