<?php

namespace App\Http\Controllers;

use App\Services\Ads\AdCampaignCheckout;
use App\Services\Promotions\PromotionCheckout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function __construct(
        private PromotionCheckout $checkout,
        private AdCampaignCheckout $campaigns,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            return response()->json(['message' => 'Stripe webhook is not configured.'], 503);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
            );
        } catch (\Throwable) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $session = $event->data->object;

        if ($event->type === 'checkout.session.completed' && ($session->payment_status ?? null) === 'paid') {
            $intent = $session->payment_intent ?? null;
            $paymentIntent = is_object($intent) ? ($intent->id ?? null) : ($intent ?: null);
            $this->checkout->activatePaidSession((string) $session->id, $paymentIntent);
            $this->campaigns->activatePaidSession((string) $session->id, $paymentIntent);
        }

        if ($event->type === 'checkout.session.expired') {
            $this->checkout->cancelSession((string) $session->id);
            $this->campaigns->cancelSession((string) $session->id);
        }

        return response()->json(['received' => true]);
    }
}
