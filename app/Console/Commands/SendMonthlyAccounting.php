<?php

namespace App\Console\Commands;

use App\Models\CompanySetting;
use App\Services\Accounting\AccountingPackage;
use Illuminate\Console\Command;

class SendMonthlyAccounting extends Command
{
    protected $signature = 'accounting:send-monthly {--year=} {--month=}';

    protected $description = 'Email the previous month accounting package to the accountant';

    public function handle(AccountingPackage $package): int
    {
        $settings = CompanySetting::current();

        if (! $settings->auto_send_monthly_report) {
            $this->info('Monthly accounting mail is off.');

            return self::SUCCESS;
        }

        $previous = now('Europe/Sofia')->subMonth();
        $year = (int) ($this->option('year') ?: $previous->year);
        $month = (int) ($this->option('month') ?: $previous->month);
        $package->send($year, $month, false);
        $this->info("Accounting package {$year}-".sprintf('%02d', $month).' sent.');

        return self::SUCCESS;
    }
}
