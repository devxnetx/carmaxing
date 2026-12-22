<?php

namespace App\Console\Commands;

use App\Services\QuietListings;
use Illuminate\Console\Command;

class WarnQuietListings extends Command
{
    protected $signature = 'listings:warn-quiet';

    protected $description = 'Email the owner once when a published ad has been quiet for two weeks';

    public function handle(QuietListings $quiet): int
    {
        $sent = $quiet->sendDue();

        if ($sent > 0) {
            $this->info("Mailed {$sent} quiet listing owner(s).");
        }

        return self::SUCCESS;
    }
}
