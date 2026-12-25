<?php

namespace App\Console\Commands;

use App\Services\Wallet\WalletTopupService;
use Illuminate\Console\Command;

class CloseExpiredProformas extends Command
{
    protected $signature = 'wallet:close-expired-proformas';

    protected $description = 'Close pro formas that were not paid in time';

    public function handle(WalletTopupService $topups): int
    {
        $this->info('Closed: '.$topups->cancelExpiredProformas());
        $this->info('Forgotten: '.$topups->forgetUnpaidOfDeletedAccounts());

        return self::SUCCESS;
    }
}
