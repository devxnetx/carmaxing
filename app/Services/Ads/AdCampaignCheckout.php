<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdCampaignCheckout
{
    public function __construct(
        private AdPricing $pricing,
        private AdCampaignInvoice $invoices,
        private WalletLedger $ledger,
    ) {}

    public function start(User $user, AdCampaign $campaign): void
    {
        if ($campaign->user_id !== $user->id || $campaign->status !== AdCampaign::PENDING) {
            throw new AdCampaignCheckoutException('campaign_forbidden');
        }

        if ($campaign->price_cents < 50) {
            throw new AdCampaignCheckoutException('campaign_price_too_low');
        }

        DB::transaction(function () use ($user, $campaign) {
            $lockedCampaign = AdCampaign::query()->whereKey($campaign->id)->lockForUpdate()->first();

            if (! $lockedCampaign || $lockedCampaign->status !== AdCampaign::PENDING || $lockedCampaign->user_id !== $user->id) {
                throw new AdCampaignCheckoutException('campaign_forbidden');
            }

            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $lockedCampaign->forceFill(['status' => AdCampaign::REVIEW])->save();
            $this->ledger->debit($lockedUser, (int) $lockedCampaign->price_cents, WalletTransaction::BANNER, $lockedCampaign->name, [
                'ad_campaign_id' => $lockedCampaign->id,
            ]);
            $campaign->status = AdCampaign::REVIEW;
            $user->wallet_balance_cents = $lockedUser->wallet_balance_cents;
        });
    }

    public function priceFor(int $impressions): int
    {
        if (! in_array($impressions, AdPricing::PACKS, true)) {
            throw new AdCampaignCheckoutException('campaign_pack_invalid');
        }

        return $this->pricing->priceCents($impressions);
    }

    public function activatePaidSession(string $sessionId, ?string $paymentIntent): void
    {
        $campaign = AdCampaign::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->first();

        if (! $campaign || $campaign->status !== AdCampaign::PENDING) {
            return;
        }

        $campaign->forceFill([
            'status' => AdCampaign::ACTIVE,
            'stripe_payment_intent_id' => $paymentIntent,
        ])->save();

        $this->invoices->issue($campaign);
    }

    public function cancelSession(string $sessionId): void
    {
        $campaign = AdCampaign::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->where('status', AdCampaign::PENDING)
            ->first();

        if ($campaign) {
            $this->deleteCampaign($campaign);
        }
    }

    public function deleteCampaign(AdCampaign $campaign): void
    {
        Storage::disk('public')->delete(array_filter([
            $campaign->desktop_image_path,
            $campaign->mobile_image_path,
            $campaign->pending_desktop_image_path,
            $campaign->pending_mobile_image_path,
        ]));
        $campaign->delete();
    }
}
