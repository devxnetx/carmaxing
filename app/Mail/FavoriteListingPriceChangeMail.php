<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\Listing;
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

class FavoriteListingPriceChangeMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public ListingPriceChange $change,
        public User $user,
    ) {
        $this->stopUrl = StopLink::forUser($user, EmailPreferences::FAVORITES);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->drop() > 0 ? 'emails.favorite_price.subject_down' : 'emails.favorite_price.subject_up', [
            'vehicle' => $this->listing->composeDisplayTitle(),
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.favorite-price', with: [
            'car' => [
                ...EmailCar::from($this->listing),
                'price' => EmailCar::euros((int) $this->change->new_price),
                'old_price' => EmailCar::euros((int) $this->change->old_price),
            ],
            'drop' => $this->drop(),
        ]);
    }

    private function drop(): int
    {
        return (int) $this->change->old_price - (int) $this->change->new_price;
    }
}
