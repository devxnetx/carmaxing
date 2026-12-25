<?php

namespace App\Mail;

use App\Models\AuctionLot;
use App\Models\SavedSearch;
use App\Models\Tender;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class SavedSearchAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, mixed>|null  $endingAuctions
     * @param  Collection<int, mixed>|null  $newCars  At most the first SavedSearchAlertService::CARS_IN_MAIL cars.
     */
    public function __construct(
        public SavedSearch $savedSearch,
        public int $newMatches,
        public int $totalMatches,
        public ?Collection $endingAuctions = null,
        public ?Collection $newCars = null,
    ) {
        $this->endingAuctions = $endingAuctions ?? collect();
        $this->newCars = $newCars ?? collect();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('messages.saved_search_alert_subject', ['name' => $this->savedSearch->name ?: config('app.name')]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.saved-search-alert',
            with: [
                'newLines' => $this->newCars->map(fn (Model $car) => $this->line($car)),
                'endingLines' => $this->endingAuctions->map(fn (Model $car) => $this->line($car)),
            ],
        );
    }

    /** @return array{title: string, url: string, price: ?string, ends_at: ?string} */
    private function line(Model $car): array
    {
        [$title, $url, $price, $endsAt] = match (true) {
            $car instanceof Tender => [
                $car->vehicleName(),
                route('tenders.show', $car),
                number_format((int) ($car->current_high_bid_amount ?: $car->starting_price)).' €',
                $car->ends_at,
            ],
            $car instanceof AuctionLot => [$car->vehicleName(), $car->detailUrl(), null, $car->auction_ends_at],
            default => [
                $car->composeDisplayTitle(),
                route('listings.show', $car),
                $car->showsNegotiablePrice()
                    ? __('messages.pricing_negotiable')
                    : number_format($car->currentPriceAmount()).' €',
                $car->isAuction() ? $car->auction_ends_at : null,
            ],
        };

        return [
            'title' => $title,
            'url' => $url,
            'price' => $price,
            'ends_at' => $endsAt?->timezone('Europe/Sofia')->format('d.m.Y H:i'),
        ];
    }
}
