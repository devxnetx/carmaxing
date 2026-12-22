<?php

namespace App\Console\Commands;

use App\Services\AuctionNotifier;
use Illuminate\Console\Command;

class NotifyAuctionEvents extends Command
{
    protected $signature = 'auctions:notify';

    protected $description = 'Email sellers and bidders when an auction is ending or has closed';

    public function handle(AuctionNotifier $notifier): int
    {
        $ending = $notifier->notifyEndingSoon();
        $closed = $notifier->notifyClosed();

        if ($ending > 0 || $closed > 0) {
            $this->info("Notified {$ending} ending auction(s) and {$closed} closed auction(s).");
        }

        return self::SUCCESS;
    }
}
