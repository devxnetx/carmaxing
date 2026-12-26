<?php

namespace App\Support;

use App\Models\Listing;

/** What an ad needs before it can be published, and which values are odd enough to ask about. */
class AdFacts
{
    public const REQUIRED = ['mileage', 'fuel_type', 'transmission'];

    public const LOWEST_USUAL_PRICE = 100;

    public const HIGHEST_USUAL_PRICE = 1000000;

    public const HIGHEST_USUAL_MILEAGE = 1000000;

    /** From here on the form stops suggesting more. Nothing depends on these when publishing. */
    public const GOOD_PHOTO_COUNT = 6;

    public const GOOD_DESCRIPTION_LENGTH = 120;

    public const VIN_LENGTH = 17;

    /** An older ad saved without the fact can still be edited, but nothing can be emptied. */
    public static function required(Listing $listing, string $field): bool
    {
        return ! $listing->exists || filled($listing->getAttribute($field));
    }

    public static function photoRequired(Listing $listing): bool
    {
        return ! $listing->exists || $listing->images()->exists();
    }

    /** Auctions often start low on purpose, so only a very high start price is odd. */
    public static function priceIsUnlikely(int $price, string $pricingType): bool
    {
        return match ($pricingType) {
            'fixed' => $price < self::LOWEST_USUAL_PRICE || $price > self::HIGHEST_USUAL_PRICE,
            'auction' => $price > self::HIGHEST_USUAL_PRICE,
            default => false,
        };
    }

    public static function mileageIsUnlikely(int $mileage): bool
    {
        return $mileage > self::HIGHEST_USUAL_MILEAGE;
    }
}
