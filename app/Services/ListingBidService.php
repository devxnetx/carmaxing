<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\User;
use App\Support\ActingProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListingBidService
{
    public function __construct(
        private ListingShowService $listingShow,
        private AuctionNotifier $notifier,
    ) {}

    public function place(Listing $listing, User $bidder, int $amount, bool $confirmHigh = false): ListingBid
    {
        $max = (int) config('auctions.max_bid', 4294967295);

        if ($amount > $max) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_too_high', ['amount' => number_format($max)]),
            ]);
        }

        $bid = DB::transaction(function () use ($listing, $bidder, $amount, $confirmHigh) {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked, $bidder);

            $minimum = $locked->nextBidMinimum();

            if ($amount < $minimum) {
                throw ValidationException::withMessages([
                    'amount' => __('messages.bid_too_low', ['amount' => number_format($minimum)]),
                ]);
            }

            $reference = max(
                (int) $locked->price,
                (int) ($locked->auction_start_price ?? 0),
                $locked->highestBidAmount(),
            );

            if ($reference > 0 && $amount > ($reference * 2) && ! $confirmHigh) {
                throw ValidationException::withMessages([
                    'amount' => __('messages.bid_confirm_high'),
                    'confirm_high_bid' => __('messages.bid_confirm_high'),
                ]);
            }

            $previousLeaderId = $locked->bids()
                ->orderByDesc('amount')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->value('user_id');

            $bid = $locked->bids()->create([
                'user_id' => $bidder->id,
                'amount' => $amount,
            ]);

            $updates = [];

            if ($amount > (int) $locked->price) {
                $updates['price'] = $amount;
            }

            $secondsLeft = $locked->auction_ends_at
                ? now()->diffInSeconds($locked->auction_ends_at, false)
                : 0;

            if ($secondsLeft > 0 && $secondsLeft <= 120) {
                $updates['auction_ends_at'] = $locked->auction_ends_at->copy()->addMinutes(2);
            }

            if ($updates !== []) {
                Listing::withoutTimestamps(fn () => $locked->update($updates));
            }

            $this->listingShow->forget($locked);
            $this->notifier->bidPlaced($locked, $bidder, $amount, $previousLeaderId ? (int) $previousLeaderId : null);
            app(ProductEvents::class)->record(ProductEvents::BID, $locked->id, $bidder->id, app(ProductEvents::class)->source());

            return $bid;
        });

        return $bid;
    }

    public function accept(Listing $listing, ListingBid $bid, User $seller): void
    {
        DB::transaction(function () use ($listing, $bid, $seller) {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $lockedBid = ListingBid::query()->whereKey($bid->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->user_id !== (int) $seller->id || (int) $lockedBid->listing_id !== (int) $locked->id) {
                abort(403);
            }

            if (! $locked->isAuction() || $locked->status !== ListingStatus::Published || $locked->accepted_bid_id) {
                abort(404);
            }

            $lockedBid->update(['accepted_at' => now()]);
            $locked->update([
                'accepted_bid_id' => $lockedBid->id,
                'price' => (int) $lockedBid->amount,
            ]);
            $locked->markSold();
            $this->listingShow->forget($locked);
            $lockedBid->loadMissing('user');

            if ($lockedBid->user) {
                $this->notifier->offerAccepted($locked, $lockedBid->user, (int) $lockedBid->amount);
            }
        });
    }

    private function assertOpen(Listing $listing, User $bidder): void
    {
        if (! $listing->isAuction() || $listing->status !== ListingStatus::Published || $listing->sellerSuspended()) {
            throw ValidationException::withMessages([
                'amount' => __('messages.bid_closed'),
            ]);
        }

        if (ActingProfile::belongsToSeller($bidder, $listing)) {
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
