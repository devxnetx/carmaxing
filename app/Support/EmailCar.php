<?php

namespace App\Support;

use App\Models\AuctionLot;
use App\Models\Listing;
use App\Models\Tender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** A car the way an email shows it: photo, name, facts and price. */
class EmailCar
{
    /** An email names this many cars. Gmail cuts longer emails, and the rest are one click away. */
    public const IN_LIST = 12;

    /** @return array{title: string, url: string, image: ?string, facts: string, price: ?string, old_price: ?string, ends_at: ?string} */
    public static function from(Model $car): array
    {
        return match (true) {
            $car instanceof Tender => self::card(
                $car->vehicleName(),
                route('tenders.show', $car),
                $car->loadMissing('images')->images->first()?->url('medium'),
                self::facts($car->year, $car->mileage, $car->fuel_type),
                self::euros((int) ($car->current_high_bid_amount ?: $car->starting_price)),
                $car->ends_at,
            ),
            $car instanceof AuctionLot => self::card(
                $car->vehicleName(),
                $car->detailUrl(),
                $car->mainImageUrl('medium'),
                self::facts($car->year, null, null),
                null,
                $car->auction_ends_at,
            ),
            default => self::listing($car),
        };
    }

    public static function euros(int $amount): string
    {
        return number_format($amount)."\u{00A0}€";
    }

    public static function time(?Carbon $time, string $format = 'd.m.Y H:i'): ?string
    {
        return $time?->copy()->timezone('Europe/Sofia')->format($format);
    }

    /** @return array<string, ?string> */
    private static function listing(Listing $listing): array
    {
        $price = $listing->showsNegotiablePrice()
            ? __('messages.pricing_negotiable')
            : self::euros($listing->currentPriceAmount());

        return self::card(
            $listing->composeDisplayTitle(),
            route('listings.show', $listing),
            $listing->loadMissing('images')->images->first()?->url('medium'),
            self::facts($listing->year, $listing->mileage, $listing->fuel_type),
            $price,
            $listing->auctionIsOpen() ? $listing->auction_ends_at : null,
        );
    }

    /** @return array<string, ?string> */
    private static function card(string $title, string $url, ?string $image, string $facts, ?string $price, ?Carbon $endsAt): array
    {
        return [
            'title' => $title,
            'url' => $url,
            // An email has no site around it, so a photo needs its full address.
            'image' => $image ? url($image) : null,
            'facts' => $facts,
            'price' => $price,
            'old_price' => null,
            'ends_at' => self::time($endsAt),
        ];
    }

    private static function facts(mixed $year, mixed $mileage, ?string $fuel): string
    {
        return implode(' · ', array_filter([
            $year,
            $mileage ? number_format((int) $mileage).' '.__('messages.km') : null,
            ListingPresenter::fuelLabel($fuel),
        ]));
    }
}
