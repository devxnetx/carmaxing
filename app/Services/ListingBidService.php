<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ListingBidService
{
    public function __construct(
        private ListingShowService $listingShow,
        private AuctionNotifier $notifier,
    ) {}

    public function place(Listing $listing, User $bidder, int $amount): ListingBid
    {
        $this->assertOpen($listing, $bidder);

        $minimum = $listing->nextBidMinimum();

        if ($amount < $minimum) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_too_low', ['amount' => number_format($minimum)]),
            ]);
        }

        $previousLeaderId = $listing->bids()
            ->orderByDesc('amount')
            ->orderByDesc('id')
            ->value('user_id');

        $bid = $listing->bids()->create([
            'user_id' => $bidder->id,
            'amount' => $amount,
        ]);

        $updates = [];

        if ($amount > (int) $listing->price) {
            $updates['price'] = $amount;
        }

        $secondsLeft = $listing->auction_ends_at
            ? now()->diffInSeconds($listing->auction_ends_at, false)
            : 0;

        if ($secondsLeft > 0 && $secondsLeft <= 120) {
            $updates['auction_ends_at'] = $listing->auction_ends_at->copy()->addMinutes(2);
        }

        if ($updates !== []) {
            $listing->update($updates);
        }

        $this->listingShow->forget($listing);
        $this->notifier->bidPlaced($listing, $bidder, $amount, $previousLeaderId ? (int) $previousLeaderId : null);
        app(ProductEvents::class)->record(ProductEvents::BID, $listing->id, $bidder->id, app(ProductEvents::class)->source());

        return $bid;
    }

    public function accept(Listing $listing, ListingBid $bid, User $seller): void
    {
        if ($listing->user_id !== $seller->id || $bid->listing_id !== $listing->id) {
            abort(403);
        }

        if (! $listing->isAuction() || $listing->status !== ListingStatus::Published || $listing->accepted_bid_id) {
            abort(404);
        }

        $bid->update(['accepted_at' => now()]);
        $listing->update([
            'accepted_bid_id' => $bid->id,
            'price' => (int) $bid->amount,
        ]);
        $listing->markSold();
        $this->listingShow->forget($listing);
        $bid->loadMissing('user');

        if ($bid->user) {
            $this->notifier->offerAccepted($listing, $bid->user, (int) $bid->amount);
        }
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
