<?php

namespace App\Mail;

use App\Mail\Concerns\CanBeStopped;
use App\Models\SavedSearch;
use App\Services\Emails\StopLink;
use App\Services\SearchFilterHelper;
use App\Support\EmailCar;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class SavedSearchAlertMail extends Mailable
{
    use CanBeStopped, Queueable, SerializesModels;

    /** @var Collection<int, mixed> */
    public Collection $endingAuctions;

    /** @var Collection<int, mixed> */
    public Collection $newCars;

    /**
     * @param  Collection<int, mixed>|null  $endingAuctions
     * @param  Collection<int, mixed>|null  $newCars  At most the first SavedSearchAlertService::CARS_IN_MAIL cars.
     */
    public function __construct(
        public SavedSearch $savedSearch,
        public int $newMatches,
        public int $totalMatches,
        ?Collection $endingAuctions = null,
        ?Collection $newCars = null,
    ) {
        $this->endingAuctions = $endingAuctions ?? collect();
        $this->newCars = $newCars ?? collect();
        $this->stopUrl = StopLink::forSearch($savedSearch);
    }

    public function envelope(): Envelope
    {
        $name = $this->savedSearch->name ?: config('app.name');

        return new Envelope(subject: $this->newMatches > 0
            ? trans_choice('emails.saved_search.subject', $this->newMatches, ['name' => $name])
            : __('emails.saved_search.subject_auctions', ['name' => $name]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.saved-search-alert', with: [
            'cars' => $this->newCars->map(EmailCar::from(...)),
            'auctions' => $this->endingAuctions->map(EmailCar::from(...)),
            'searchUrl' => app(SearchFilterHelper::class)->searchUrlFromFilters($this->savedSearch->filters ?? []),
        ]);
    }
}
