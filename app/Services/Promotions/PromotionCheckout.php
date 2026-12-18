<?php

namespace App\Services\Promotions;

use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;

class PromotionCheckout
{
    public function __construct(private PromotionCheckoutGateway $gateway) {}

    public function start(User $user, Listing $listing, PromotionPlan $plan): string
    {
        if ($listing->user_id !== $user->id) {
            throw new PromotionCheckoutException('boost_forbidden');
        }

        if (! $listing->status->isPublic()) {
            throw new PromotionCheckoutException('boost_not_published');
        }

        if (! $plan->is_active) {
            throw new PromotionCheckoutException('boost_plan_unavailable');
        }

        if ($listing->activePromotion()->exists()) {
            throw new PromotionCheckoutException('boost_already_active');
        }

        if (! config('services.stripe.secret')) {
            throw new PromotionCheckoutException('boost_not_configured');
        }

        $promotion = ListingPromotion::query()->create([
            'listing_id' => $listing->id,
            'promotion_plan_id' => $plan->id,
            'user_id' => $user->id,
            'plan_name' => $plan->name,
            'plan_description' => $plan->description,
            'price_cents' => $plan->price_cents,
            'currency' => $plan->currency ?: 'EUR',
            'duration_days' => $plan->duration_days,
            'border_color' => $plan->border_color,
            'priority' => $plan->priority,
            'status' => ListingPromotion::PENDING,
        ]);

        try {
            $session = $this->gateway->createSession(
                $promotion,
                route('listings.promote.success').'?session_id={CHECKOUT_SESSION_ID}',
                route('listings.promote.cancel').'?session_id={CHECKOUT_SESSION_ID}',
            );
        } catch (\Throwable $exception) {
            $promotion->delete();

            throw $exception;
        }

        $promotion->update(['stripe_checkout_session_id' => $session['id']]);

        return $session['url'];
    }

    public function activatePaidSession(string $sessionId, ?string $paymentIntent): void
    {
        $promotion = ListingPromotion::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->first();

        if (! $promotion || $promotion->status !== ListingPromotion::PENDING) {
            return;
        }

        $promotion->forceFill([
            'status' => ListingPromotion::ACTIVE,
            'starts_at' => now(),
            'ends_at' => now()->addDays((int) $promotion->duration_days),
            'stripe_payment_intent_id' => $paymentIntent,
        ])->save();

        app(PromotionInvoice::class)->issue($promotion);
    }

    public function cancelSession(string $sessionId): void
    {
        ListingPromotion::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->where('status', ListingPromotion::PENDING)
            ->update(['status' => ListingPromotion::CANCELED]);
    }
}
