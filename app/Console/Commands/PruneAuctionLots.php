<?php

namespace App\Console\Commands;

use App\Models\AuctionLot;
use Illuminate\Console\Command;

class PruneAuctionLots extends Command
{
    protected $signature = 'us-auctions:prune';

    protected $description = 'Delete US auction cars that ended or disappeared long ago';

    public function handle(): int
    {
        $before = now()->subDays((int) config('us_auctions.delete_after_days'));

        $deleted = AuctionLot::query()
            ->where(fn ($query) => $query
                ->where('last_seen_at', '<', $before)
                ->orWhere('auction_ends_at', '<', $before)
                ->orWhere(fn ($unseen) => $unseen->whereNull('last_seen_at')->where('created_at', '<', $before)))
            ->delete();

        $this->info("Deleted {$deleted} ended US auction car(s).");

        return self::SUCCESS;
    }
}
