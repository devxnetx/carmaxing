<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\ListingPriceChange;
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

class PriceDigestMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    /** @param  Collection<int, ListingPriceChange>  $changes */
    public function __construct(
        public User $user,
        public Collection $changes,
    ) {
        $this->stopUrl = StopLink::forUser($user, EmailPreferences::PRICE_DIGEST);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.price_digest.subject', ['count' => $this->changes->count()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.price-digest', with: [
            'cars' => $this->changes->take(EmailCar::IN_LIST)->map(fn (ListingPriceChange $change) => [
                ...EmailCar::from($change->listing),
                'price' => EmailCar::euros((int) $change->new_price),
                'old_price' => EmailCar::euros((int) $change->old_price),
            ]),
        ]);
    }
}
