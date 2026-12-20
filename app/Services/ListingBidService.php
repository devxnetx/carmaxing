<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ListingBidService
{
    public function __construct(private ListingShowService $listingShow) {}

    public function place(Listing $listing, User $bidder, int $amount): ListingBid
    {
        $this->assertOpen($listing, $bidder);

        $minimum = $listing->nextBidMinimum();

        if ($amount < $minimum) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_too_low', ['amount' => number_format($minimum)]),
            ]);
        }

        $bid = $listing->bids()->create([
            'user_id' => $bidder->id,
            'amount' => $amount,
        ]);

        if ($amount > (int) $listing->price) {
            $listing->update(['price' => $amount]);
        }

        $this->listingShow->forget($listing);

        return $bid;
    }

    public function accept(Listing $listing, ListingBid $bid, User $seller): void
    {
        if ($listing->user_id !== $seller->id || $bid->listing_id !== $listing->id) {
            abort(403);
        }

        if (! $listing->isAuction()) {
            abort(404);
        }

        ListingBid::query()
            ->where('listing_id', $listing->id)
            ->whereNotNull('accepted_at')
            ->update(['accepted_at' => null]);

        $bid->update(['accepted_at' => now()]);
        $listing->update(['accepted_bid_id' => $bid->id]);
        $this->listingShow->forget($listing);
    }

    private function assertOpen(Listing $listing, User $bidder): void
    {
        if (! $listing->isAuction() || $listing->status !== ListingStatus::Published) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_closed'),
            ]);
        }

        if ($listing->user_id === $bidder->id) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_own_listing'),
            ]);
        }

        if ($listing->accepted_bid_id || ! $listing->auction_ends_at || $listing->auction_ends_at->isPast()) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_closed'),
            ]);
        }
    }
}
