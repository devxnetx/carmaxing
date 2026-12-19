<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class AdCampaignCheckout
{
    public function __construct(
        private AdCampaignCheckoutGateway $gateway,
        private AdPricing $pricing,
        private AdCampaignInvoice $invoices,
    ) {}

    public function start(User $user, AdCampaign $campaign): string
    {
        if ($campaign->user_id !== $user->id || $campaign->status !== AdCampaign::PENDING) {
            throw new AdCampaignCheckoutException('campaign_forbidden');
        }

        if (! config('services.stripe.secret')) {
            throw new AdCampaignCheckoutException('boost_not_configured');
        }

        if ($campaign->price_cents < 50) {
            throw new AdCampaignCheckoutException('campaign_price_too_low');
        }

        try {
            $session = $this->gateway->createSession(
                $campaign,
                route('campaigns.checkout.success').'?session_id={CHECKOUT_SESSION_ID}',
                route('campaigns.checkout.cancel').'?session_id={CHECKOUT_SESSION_ID}',
            );
        } catch (\Throwable $exception) {
            $this->deleteCampaign($campaign);

            throw $exception;
        }

        $campaign->update(['stripe_checkout_session_id' => $session['id']]);

        return $session['url'];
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
        ]));
        $campaign->delete();
    }
}
