<?php

namespace App\Services\Promotions;

use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;

class PromotionCheckout
{
    public function __construct(private PromotionCheckoutGateway $gateway) {}

    public function start(User $user, Listing $listing, PromotionPlan $plan, ?string $returnUrl = null): string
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

        $returnUrl = $this->appReturnUrl($returnUrl);

        try {
            $session = $this->gateway->createSession(
                $promotion,
                $this->callbackUrl('listings.promote.success', $returnUrl),
                $this->callbackUrl('listings.promote.cancel', $returnUrl),
            );
        } catch (\Throwable $exception) {
            $promotion->delete();

            throw $exception;
        }

        $promotion->update(['stripe_checkout_session_id' => $session['id']]);

        return $session['url'];
    }

    public function appReturnUrl(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) < 8 || strlen($url) > 500 || preg_match('/[\s\x00-\x1f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['exp', 'exps', 'carmaxing'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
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

    private function callbackUrl(string $routeName, ?string $returnUrl): string
    {
        $url = route($routeName).'?session_id={CHECKOUT_SESSION_ID}';

        if ($returnUrl !== null) {
            $url .= '&app_return='.rawurlencode($returnUrl);
        }

        return $url;
    }
}
