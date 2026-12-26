<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\Listing;
use App\Models\User;
use App\Services\Emails\EmailPreferences;
use App\Services\Emails\StopLink;
use App\Services\SearchFilterHelper;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FavoriteListingArchivedMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    public function __construct(
        public Listing $listing,
        public User $user,
    ) {
        $this->stopUrl = StopLink::forUser($user, EmailPreferences::FAVORITES);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.favorite_gone.subject', ['vehicle' => $this->listing->composeDisplayTitle()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.favorite-listing-archived', with: [
            'car' => [...EmailCar::from($this->listing), 'price' => null],
            'similarUrl' => app(SearchFilterHelper::class)->searchUrlFromFilters(array_filter([
                'brand_id' => $this->listing->brand_id,
                'model_id' => $this->listing->model_id,
            ])),
        ]);
    }
}
