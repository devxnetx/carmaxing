<?php

namespace App\Console\Commands;

use App\Services\Wallet\WalletTopupService;
use Illuminate\Console\Command;

class CheckStripeTopups extends Command
{
    protected $signature = 'wallet:check-stripe';

    protected $description = 'Finish top-ups that were paid in Stripe while the webhook did not arrive';

    public function handle(WalletTopupService $topups): int
    {
        $result = $topups->checkStripe();
        $this->info('Finished: '.$result['finished'].', failed checks: '.$result['failed']);

        return self::SUCCESS;
    }
}
