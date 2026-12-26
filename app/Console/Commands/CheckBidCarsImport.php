<?php

namespace App\Console\Commands;

use App\Mail\TeamNoticeMail;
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
            $locale = $admin->preferredLocale();
            $title = __('emails.team.import_title', [], $locale);

            Mail::to($admin)->send(new TeamNoticeMail(
                $title,
                $title,
                __('admin.us_import_overdue', ['time' => $last->completed_at->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i')], $locale).' '
                    .__('admin.us_import_overdue_effect', ['days' => config('us_auctions.stale_after_days')], $locale),
                route('admin.imports.index'),
            ));
        }

        $last->update(['stale_alerted_at' => now()]);
        $this->warn("The last US auction import finished {$last->completed_at}. Told {$admins->count()} admin(s).");

        return self::SUCCESS;
    }
}
