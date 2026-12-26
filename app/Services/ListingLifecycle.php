<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Mail\ListingExpiryMail;
use App\Models\Listing;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Promotions\PromotionCheckoutException;
use App\Services\Wallet\WalletLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ListingLifecycle
{
    public const MONTHS = 6;

    public const BUMP_PRICE_KEY = 'bump_price_cents';

    public const RENEWAL_PRICE_KEY = 'listing_renewal_price_cents';

    public const DEFAULT_BUMP_CENTS = 100;

    public const DEFAULT_RENEWAL_CENTS = 500;

    public function __construct(
        private WalletLedger $ledger,
        private PlatformSettings $settings,
    ) {}

    public function bumpPriceCents(): int
    {
        return $this->price(self::BUMP_PRICE_KEY, self::DEFAULT_BUMP_CENTS);
    }

    public function renewalPriceCents(): int
    {
        return $this->price(self::RENEWAL_PRICE_KEY, self::DEFAULT_RENEWAL_CENTS);
    }

    public function setPrices(int $bumpCents, int $renewalCents): void
    {
        $this->settings->set(self::BUMP_PRICE_KEY, (string) $bumpCents);
        $this->settings->set(self::RENEWAL_PRICE_KEY, (string) $renewalCents);
    }

    public function grantExistingPublishedAds(): int
    {
        return Listing::query()
            ->where('status', ListingStatus::Published)
            ->whereNull('expires_at')
            ->toBase()->update(['expires_at' => now()->addMonths(self::MONTHS)]);
    }

    public function publish(Listing $listing): void
    {
        $wasInactive = $listing->status?->isInactive() ?? false;
        $listing->status = ListingStatus::Published;
        $listing->archived_at = null;

        if ($listing->published_at === null) {
            $listing->published_at = now();
        }

        $this->ensureClock($listing);

        if ($wasInactive) {
            $this->restartAuction($listing);
        }

        app(ListingChat::class)->reopenSoldForListing($listing);
    }

    public function ensureClock(Listing $listing): void
    {
        if ($listing->status !== ListingStatus::Published) {
            return;
        }

        if ($listing->expires_at === null) {
            $listing->expires_at = now()->addMonths(self::MONTHS);
            $listing->free_renewal_used = false;
        }

        if ($listing->published_at === null) {
            $listing->published_at = now();
        }

        $this->copyFirstAttribution($listing);
        $listing->save();
    }

    public function bump(User $user, Listing $listing): void
    {
        $this->assertOwner($user, $listing);

        if (! $listing->status->isPublic()) {
            throw new PromotionCheckoutException('boost_not_published');
        }

        if ($listing->adExpired()) {
            throw new PromotionCheckoutException('listing_expired');
        }

        DB::transaction(function () use ($user, $listing) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $listing->refresh();
            $this->assertOwner($locked, $listing);

            if (! $listing->status->isPublic() || $listing->adExpired()) {
                throw new PromotionCheckoutException('listing_expired');
            }

            $price = $this->bumpPriceCents();
            $this->ledger->debit($locked, $price, WalletTransaction::BUMP, __('messages.bump_spent', [
                'title' => $listing->title,
            ]), [
                'listing_id' => $listing->id,
            ]);

            Listing::withoutTimestamps(fn () => $listing->forceFill(['published_at' => now()])->save());
            $user->wallet_balance_cents = $locked->wallet_balance_cents;
        });
    }

    public function renew(User $user, Listing $listing): void
    {
        $this->assertOwner($user, $listing);

        if ($listing->status === ListingStatus::Sold) {
            throw new PromotionCheckoutException('listing_expired');
        }

        DB::transaction(function () use ($user, $listing) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();
            $current = Listing::query()->whereKey($listing->id)->lockForUpdate()->first();
            $this->assertOwner($locked, $current);

            if ($current->status === ListingStatus::Sold) {
                throw new PromotionCheckoutException('listing_expired');
            }

            if (! $current->free_renewal_used) {
                $this->extend($current);
                Listing::withoutTimestamps(fn () => $current->save());
                $listing->setRawAttributes($current->getAttributes(), true);

                return;
            }

            $this->ledger->debit($locked, $this->renewalPriceCents(), WalletTransaction::LISTING_RENEWAL, __('messages.renew_spent', [
                'title' => $current->title,
            ]), [
                'listing_id' => $current->id,
            ]);

            $this->extend($current);
            Listing::withoutTimestamps(fn () => $current->save());
            $listing->setRawAttributes($current->getAttributes(), true);
            $user->wallet_balance_cents = $locked->wallet_balance_cents;
        });
    }

    public function warnExpiring(): int
    {
        $sent = 0;

        Listing::query()
            ->where('status', ListingStatus::Published)
            ->fromActiveSeller()
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays(7))
            ->whereNull('expiry_warning_sent_at')
            ->eachById(function (Listing $listing) use (&$sent) {
                $claimed = Listing::query()
                    ->whereKey($listing->id)
                    ->whereNull('expiry_warning_sent_at')
                    ->toBase()->update(['expiry_warning_sent_at' => now()]);

                if ($claimed !== 1) {
                    return;
                }

                $listing->refresh();
                $user = $listing->user;

                if (! $user?->email) {
                    return;
                }

                try {
                    Mail::to($user)->locale($user->locale ?: 'bg')->send(new ListingExpiryMail($listing->fresh(), $user));
                    $sent++;
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

        return $sent;
    }

    /** The bidders of an ad that was taken down were told that it is over, so its auction starts from the beginning. */
    private function restartAuction(Listing $listing): void
    {
        if ($listing->isAuction()) {
            app(AuctionRestart::class)->begin($listing);
        }
    }

    private function extend(Listing $listing): void
    {
        $wasInactive = $listing->status?->isInactive() ?? false;
        $base = $listing->expires_at && $listing->expires_at->isFuture()
            ? $listing->expires_at->copy()
            : now();

        $listing->expires_at = $base->addMonths(self::MONTHS);
        $listing->free_renewal_used = true;
        $listing->expiry_warning_sent_at = null;
        $listing->status = ListingStatus::Published;
        $listing->archived_at = null;
        $listing->published_at = $listing->published_at ?? now();

        if ($wasInactive) {
            $this->restartAuction($listing);
        }
    }

    private function copyFirstAttribution(Listing $listing): void
    {
        if ($listing->acquisition_source || $listing->acquisition_medium || $listing->acquisition_campaign) {
            return;
        }

        $user = $listing->relationLoaded('user') ? $listing->user : $listing->user()->first();

        if (! $user || (! $user->utm_source && ! $user->utm_medium && ! $user->utm_campaign)) {
            return;
        }

        $earlier = Listing::query()
            ->where('user_id', $listing->user_id)
            ->whereNotNull('published_at')
            ->when($listing->exists, fn ($query) => $query->whereKeyNot($listing->id))
            ->exists();

        if ($earlier) {
            return;
        }

        $listing->acquisition_source = $user->utm_source;
        $listing->acquisition_medium = $user->utm_medium;
        $listing->acquisition_campaign = $user->utm_campaign;
    }

    private function assertOwner(User $user, Listing $listing): void
    {
        if ($listing->user_id !== $user->id) {
            throw new PromotionCheckoutException('boost_forbidden');
        }
    }

    private function price(string $key, int $default): int
    {
        $value = (int) $this->settings->get($key, (string) $default);

        return max(50, $value);
    }
}
