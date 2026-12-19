<?php

namespace App\Services\Ads;

use App\Models\AdCampaign;
use Stripe\StripeClient;

class StripeAdCampaignCheckoutGateway implements AdCampaignCheckoutGateway
{
    public function createSession(AdCampaign $campaign, string $successUrl, string $cancelUrl): array
    {
        $campaign->loadMissing('user');

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $campaign->user->email,
            'client_reference_id' => 'ad-'.$campaign->id,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => [
                'ad_campaign_id' => (string) $campaign->id,
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($campaign->currency ?: 'eur'),
                    'unit_amount' => $campaign->price_cents,
                    'product_data' => [
                        'name' => mb_substr($campaign->name.' — '.$campaign->spot->label(), 0, 120),
                    ],
                ],
            ]],
        ]);

        return [
            'id' => (string) $session->id,
            'url' => (string) $session->url,
        ];
    }

    public function retrieve(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);
        $intent = $session->payment_intent;

        return [
            'id' => (string) $session->id,
            'payment_status' => (string) $session->payment_status,
            'payment_intent' => is_object($intent) ? ($intent->id ?? null) : ($intent ?: null),
        ];
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) config('services.stripe.secret'));
    }
}
