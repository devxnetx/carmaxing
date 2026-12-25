<?php

namespace App\Console\Commands;

use App\Mail\BidCarsImportOverdueMail;
use App\Models\BidCarsImportRun;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class CheckBidCarsImport extends Command
{
    protected $signature = 'us-auctions:check-import';

    protected $description = 'Email the admins once when the US auction import has stopped';

    public function handle(): int
    {
        $last = BidCarsImportRun::overdue();

        if (! $last || $last->stale_alerted_at) {
            return self::SUCCESS;
        }

        $admins = User::query()
            ->whereHas('roles', fn ($query) => $query->where('slug', Role::ADMIN))
            ->whereNull('suspended_at')
            ->whereNotNull('email')
            ->get();

        foreach ($admins as $admin) {
            Mail::to($admin->email)->send(new BidCarsImportOverdueMail($last->completed_at));
        }

        $last->update(['stale_alerted_at' => now()]);
        $this->warn("The last US auction import finished {$last->completed_at}. Told {$admins->count()} admin(s).");

        return self::SUCCESS;
    }
}
