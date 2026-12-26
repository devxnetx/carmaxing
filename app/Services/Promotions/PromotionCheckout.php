<?php

namespace App\Services\Promotions;

use App\Models\Listing;
use App\Models\ListingPromotion;
use App\Models\PromotionPlan;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\ProductEvents;
use App\Services\Wallet\WalletLedger;
use Illuminate\Support\Facades\DB;

class PromotionCheckout
{
    public function __construct(private WalletLedger $ledger) {}

    public function start(User $user, Listing $listing, PromotionPlan $plan): ListingPromotion
    {
        if ($listing->user_id !== $user->id) {
            throw new PromotionCheckoutException('boost_forbidden');
        }

        if (! $listing->status->isPublic()) {
            throw new PromotionCheckoutException('boost_not_published');
        }

        // Paid ads are shown among the whole cars, where a car for parts never is.
        if ($listing->for_parts) {
            throw new PromotionCheckoutException('boost_not_for_parts');
        }

        if ($listing->adExpired()) {
            throw new PromotionCheckoutException('listing_expired');
        }

        if (! $plan->is_active) {
            throw new PromotionCheckoutException('boost_plan_unavailable');
        }

        if ($listing->activePromotion()->exists()) {
            throw new PromotionCheckoutException('boost_already_active');
        }

        return DB::transaction(function () use ($user, $listing, $plan) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $listing->refresh();

            if ($listing->user_id !== $locked->id) {
                throw new PromotionCheckoutException('boost_forbidden');
            }

            if ($listing->activePromotion()->exists()) {
                throw new PromotionCheckoutException('boost_already_active');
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
                'status' => ListingPromotion::ACTIVE,
                'starts_at' => now(),
                'ends_at' => now()->addDays((int) $plan->duration_days),
            ]);

            if ((int) $plan->price_cents > 0) {
                $this->ledger->debit($locked, (int) $plan->price_cents, WalletTransaction::BOOST, $plan->name.' — '.$listing->title, [
                    'listing_id' => $listing->id,
                    'listing_promotion_id' => $promotion->id,
                ]);
            }

            $user->wallet_balance_cents = $locked->wallet_balance_cents;

            $events = app(ProductEvents::class);
            $source = $events->source();
            $events->record(ProductEvents::BOOST_STARTED, $listing->id, $user->id, $source);
            $events->record(ProductEvents::BOOST_PAID, $listing->id, $user->id, $source);

            return $promotion;
        });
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
        app(ProductEvents::class)->record(ProductEvents::BOOST_PAID, $promotion->listing_id, $promotion->user_id, 'web');
    }

    public function cancelSession(string $sessionId): void
    {
        ListingPromotion::query()
            ->where('stripe_checkout_session_id', $sessionId)
            ->where('status', ListingPromotion::PENDING)
            ->update(['status' => ListingPromotion::CANCELED]);
    }
}
