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

    /** Gives back only the views that were not shown. A banner can be refused after a change, when a part of it has already run. */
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

            $refund = $locked->unusedCents();

            if ($refund < 1 || $locked->user_id === null) {
                return;
            }

            $owner = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();

            if (! $owner) {
                return;
            }

            $this->ledger->credit($owner, $refund, WalletTransaction::BANNER, (string) $locked->name, [
                'ad_campaign_id' => $locked->id,
                'is_test' => WalletTransaction::query()
                    ->where('ad_campaign_id', $locked->id)
                    ->where('direction', WalletTransaction::DEBIT)
                    ->first()?->is_test,
            ]);
        });
    }
}
