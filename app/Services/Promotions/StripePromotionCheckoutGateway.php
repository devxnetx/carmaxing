<?php

namespace App\Services\Promotions;

use App\Models\ListingPromotion;
use Stripe\StripeClient;

class StripePromotionCheckoutGateway implements PromotionCheckoutGateway
{
    public function createSession(ListingPromotion $promotion, string $successUrl, string $cancelUrl): array
    {
        $promotion->loadMissing(['user', 'listing']);

        $description = trim((string) $promotion->plan_description);
        $product = [
            'name' => mb_substr($promotion->plan_name.' — '.$promotion->listing->composeDisplayTitle(), 0, 120),
        ];

        if ($description !== '') {
            $product['description'] = mb_substr($description, 0, 500);
        }

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'customer_email' => $promotion->user->email,
            'client_reference_id' => (string) $promotion->id,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => [
                'listing_promotion_id' => (string) $promotion->id,
            ],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($promotion->currency ?: 'eur'),
                    'unit_amount' => $promotion->price_cents,
                    'product_data' => $product,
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
