<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletLedger;
use Illuminate\Support\Facades\DB;

class AdCampaignReview
{
    public function __construct(private WalletLedger $ledger) {}

    public function approve(AdCampaign $campaign, User $admin): void
    {
        DB::transaction(function () use ($campaign, $admin) {
            $locked = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== AdCampaign::REVIEW) {
                throw new AdCampaignCheckoutException('campaign_forbidden');
            }

            $locked->forceFill([
                'status' => AdCampaign::ACTIVE,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->name,
                'refusal_reason' => null,
            ])->save();
        });
    }

    public function refuse(AdCampaign $campaign, User $admin, string $reason): void
    {
        DB::transaction(function () use ($campaign, $admin, $reason) {
            $locked = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== AdCampaign::REVIEW) {
                throw new AdCampaignCheckoutException('campaign_forbidden');
            }

            $locked->forceFill([
                'status' => AdCampaign::REFUSED,
                'refusal_reason' => $reason,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->name,
            ])->save();

            if ((int) $locked->price_cents < 1 || $locked->user_id === null) {
                return;
            }

            $owner = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();

            if (! $owner) {
                return;
            }

            $this->ledger->credit($owner, (int) $locked->price_cents, WalletTransaction::BANNER, (string) $locked->name, [
                'ad_campaign_id' => $locked->id,
            ]);
        });
    }
}
