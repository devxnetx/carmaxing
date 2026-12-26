<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Mail\AuctionNoticeMail;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AuctionNotifier
{
    public function bidPlaced(Listing $listing, User $bidder, int $amount, ?int $previousLeaderId): void
    {
        $listing->loadMissing(['user', 'brand', 'model.parent']);
        $this->send($listing->user, $listing, 'new_bid', $amount);

        if ($previousLeaderId && (int) $previousLeaderId !== (int) $bidder->id) {
            $this->send(User::query()->find($previousLeaderId), $listing, 'outbid', $amount);
        }
    }

    public function offerAccepted(Listing $listing, User $winner, int $amount): void
    {
        $listing->loadMissing(['brand', 'model.parent']);
        $this->send($winner, $listing, 'you_won', $amount);

        foreach ($this->bidders($listing, $winner->id) as $user) {
            $this->send($user, $listing, 'accepted_other', $amount);
        }
    }

    public function auctionCancelled(Listing $listing, string $reason): void
    {
        $listing->loadMissing(['brand', 'model.parent']);

        foreach ($this->bidders($listing) as $user) {
            $this->send($user, $listing, 'cancelled', null, $reason);
        }
    }

    /** @param  'restarted'|'dropped'  $kind */
    public function bidsDropped(Listing $listing, string $kind): void
    {
        $listing->loadMissing(['brand', 'model.parent']);

        foreach ($this->bidders($listing) as $user) {
            $this->send($user, $listing, $kind);
        }
    }

    public function notifyEndingSoon(): int
    {
        $ids = Listing::query()
            ->where('pricing_type', 'auction')
            ->where('status', ListingStatus::Published)
            ->fromActiveSeller()
            ->whereNull('accepted_bid_id')
            ->whereNull('auction_ending_notified_at')
            ->whereNotNull('auction_ends_at')
            ->where('auction_ends_at', '>', now())
            ->where('auction_ends_at', '<=', now()->addHour())
            ->pluck('id');

        return $this->claimAndSend($ids, 'auction_ending_notified_at', 'ending_soon', 'ending_soon');
    }

    public function notifyClosed(): int
    {
        $ids = Listing::query()
            ->where('pricing_type', 'auction')
            ->where('status', ListingStatus::Published)
            ->fromActiveSeller()
            ->whereNull('accepted_bid_id')
            ->whereNull('auction_closed_notified_at')
            ->whereNotNull('auction_ends_at')
            ->where('auction_ends_at', '<=', now())
            ->pluck('id');

        return $this->claimAndSend($ids, 'auction_closed_notified_at', 'closed_seller', 'closed_bidder');
    }

    /**
     * @param  Collection<int, int|string>  $ids
     */
    private function claimAndSend(Collection $ids, string $column, string $sellerKind, string $bidderKind): int
    {
        $count = 0;

        foreach ($ids as $id) {
            $claimed = Listing::query()
                ->whereKey($id)
                ->whereNull($column)
                ->toBase()->update([$column => now()]);

            if ($claimed === 0) {
                continue;
            }

            $listing = Listing::query()->with(['user', 'brand', 'model.parent'])->find($id);

            if (! $listing) {
                continue;
            }

            $this->send($listing->user, $listing, $sellerKind);
            foreach ($this->bidders($listing) as $user) {
                $this->send($user, $listing, $bidderKind);
            }
            $count++;
        }

        return $count;
    }

    /** @return Collection<int, User> */
    private function bidders(Listing $listing, ?int $exceptUserId = null): Collection
    {
        $except = array_filter([(int) $listing->user_id, $exceptUserId]);

        return User::query()
            ->whereIn('id', $listing->bids()->distinct()->pluck('user_id'))
            ->whereNotIn('id', $except)
            ->get();
    }

    private function send(?User $user, Listing $listing, string $kind, ?int $amount = null, string $reason = ''): void
    {
        if (! $user || ! $user->email) {
            return;
        }

        try {
            Mail::to($user)->locale($user->locale ?: 'bg')->send(
                new AuctionNoticeMail($listing, $user, $kind, $amount, $reason),
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
