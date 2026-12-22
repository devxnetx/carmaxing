<?php

namespace App\Console\Commands;

use App\Services\ListingLifecycle;
use Illuminate\Console\Command;

class WarnListingExpiry extends Command
{
    protected $signature = 'listings:warn-expiry';

    protected $description = 'Email owners seven days before a free ad period ends';

    public function handle(ListingLifecycle $lifecycle): int
    {
        $sent = $lifecycle->warnExpiring();

        if ($sent > 0) {
            $this->info("Warned {$sent} listing owner(s).");
        }

        return self::SUCCESS;
    }
}
