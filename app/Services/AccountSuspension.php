<?php

namespace App\Services;

use App\Mail\SuspensionNoticeMail;
use App\Models\Company;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class AccountSuspension
{
    public function suspendUser(User $user, User $admin, string $reason): void
    {
        $user->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => $reason,
            'suspended_by' => $admin->name,
        ])->save();

        $this->endLogins($user);
        $this->stopAuctions(Listing::query()->where('user_id', $user->id), $reason);
        $this->notify($user, $reason, null);
        $this->forgetGridCounts();
    }

    public function restoreUser(User $user): void
    {
        $user->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'suspended_by' => null,
        ])->save();

        $this->forgetGridCounts();
    }

    public function suspendCompany(Company $company, User $admin, string $reason): void
    {
        $company->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => $reason,
            'suspended_by' => $admin->name,
        ])->save();

        $this->stopAuctions(Listing::query()->where('company_id', $company->id), $reason);

        $company->loadMissing('user');

        if ($company->user) {
            $this->notify($company->user, $reason, $company->name);
        }

        $this->forgetGridCounts();
    }

    public function restoreCompany(Company $company): void
    {
        $company->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
            'suspended_by' => null,
        ])->save();

        $this->forgetGridCounts();
    }

    private function endLogins(User $user): void
    {
        $user->tokens()->delete();
        $user->forceFill(['remember_token' => null])->save();

        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    private function stopAuctions(Builder $query, string $reason): void
    {
        $query->where('pricing_type', 'auction')
            ->whereNull('accepted_bid_id')
            ->where('auction_ends_at', '>', now())
            ->orderBy('id')
            ->each(function (Listing $listing) use ($reason): void {
                $listing->stopOpenAuction($reason);
            });
    }

    private function forgetGridCounts(): void
    {
        Cache::increment('listings-grid-version');
    }

    private function notify(User $user, string $reason, ?string $companyName): void
    {
        if (! $user->email) {
            return;
        }

        try {
            Mail::to($user)->locale($user->locale ?: 'bg')->send(
                new SuspensionNoticeMail($reason, $companyName),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
