<?php

namespace App\Support;

use App\Models\Listing;
use App\Services\VinDuplicate;
use Illuminate\Validation\ValidationException;

class AuctionIdentity
{
    /**
     * After the first bid, the car and the way it is priced stay as they are.
     * Once the auction is over, the seller may sell the car another way. The old bids are then removed.
     *
     * @param  array<string, mixed>  $incoming
     */
    public static function assertUnchanged(Listing $listing, array $incoming, bool $priceMeansStart = false): void
    {
        if (! $listing->exists || ! $listing->bids()->exists()) {
            return;
        }

        if ($listing->auctionCanRestart() && in_array($incoming['pricing_type'] ?? null, ['fixed', 'negotiable'], true)) {
            return;
        }

        $errors = [];

        if (array_key_exists('pricing_type', $incoming)) {
            $next = (string) $incoming['pricing_type'];

            if ($next !== (string) $listing->pricing_type) {
                $errors['pricing_type'] = __('messages.auction_locked');
            }
        }

        if (array_key_exists('price', $incoming) && $incoming['price'] !== null && $incoming['price'] !== '') {
            $sent = (int) $incoming['price'];
            $allowed = $priceMeansStart
                ? (int) ($listing->auction_start_price ?: $listing->price)
                : (int) $listing->price;

            if ($sent !== $allowed) {
                $errors['price'] = __('messages.auction_locked');
            }
        }

        foreach (['brand_id', 'model_id', 'year'] as $field) {
            if (! array_key_exists($field, $incoming) || $incoming[$field] === null || $incoming[$field] === '') {
                continue;
            }

            if ((int) $incoming[$field] !== (int) $listing->{$field}) {
                $errors[$field] = __('messages.auction_locked');
            }
        }

        foreach (['custom_brand', 'custom_model'] as $field) {
            if (array_key_exists($field, $incoming) && (string) $incoming[$field] !== (string) $listing->{$field}) {
                $errors[$field] = __('messages.auction_locked');
            }
        }

        if (array_key_exists('vin', $incoming)) {
            $sent = VinDuplicate::normalize(is_string($incoming['vin']) ? $incoming['vin'] : null);
            $current = VinDuplicate::normalize($listing->vin);

            if ($sent !== $current) {
                $errors['vin'] = __('messages.auction_locked');
            }
        }

        if (array_key_exists('mileage', $incoming)) {
            $sent = $incoming['mileage'] === null || $incoming['mileage'] === '' ? null : (int) $incoming['mileage'];
            $current = $listing->mileage === null ? null : (int) $listing->mileage;

            if ($sent !== $current) {
                $errors['mileage'] = __('messages.auction_locked');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
