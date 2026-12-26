<?php

namespace App\Services;

use App\Models\Listing;
use App\Services\Promotions\PromotionCheckoutException;
use Illuminate\Support\Facades\DB;

/** Sells a car again after its auction is over: a new auction without the old bids, or another kind of price. */
class AuctionRestart
{
    public const DAYS = 14;

    public function __construct(private AuctionNotifier $notifier) {}

    /** The seller asks for it. A running auction can't be restarted, or its bidders would lose their bids. */
    public function restart(Listing $listing): void
    {
        DB::transaction(function () use ($listing) {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();

            if (! $locked->auctionCanRestart()) {
                throw new PromotionCheckoutException('auction_restart_not_possible');
            }

            if ($locked->adExpired()) {
                throw new PromotionCheckoutException('listing_expired');
            }

            $this->begin($locked);
            $listing->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Starts the auction from the beginning. The bidders are told that their old bids don't count. */
    public function begin(Listing $listing): void
    {
        $start = (int) ($listing->auction_start_price ?: $listing->price);

        $listing->forceFill([
            'accepted_bid_id' => null,
            'auction_start_price' => $start,
            'price' => $start,
            'auction_ends_at' => now()->addDays(self::DAYS),
            'auction_ending_notified_at' => null,
            'auction_closed_notified_at' => null,
        ])->save();

        $this->dropBids($listing, 'restarted');
    }

    /** @param  'restarted'|'dropped'  $notice */
    public function dropBids(Listing $listing, string $notice): void
    {
        if ($listing->bids()->doesntExist()) {
            return;
        }

        $this->notifier->bidsDropped($listing, $notice);
        $listing->bids()->delete();
        $listing->unsetRelation('bids')->unsetRelation('acceptedBid');
    }
}
