<?php

namespace App\Services;

use App\Mail\AccountDeletedMail;
use App\Models\AdCampaign;
use App\Models\BillingProfile;
use App\Models\ContactMessage;
use App\Models\Conversation;
use App\Models\Invoice;
use App\Models\Listing;
use App\Models\ListingBid;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Tender;
use App\Models\User;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\Tenders\TenderBidService;
use App\Services\Wallet\WalletLedger;
use App\Services\Wallet\WalletRefundDesk;
use App\Services\Wallet\WalletTopupService;
use App\Support\Money;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a person's account for good, with everything they published.
 *
 * The law wants invoices and the records behind them to stay. Then the row in
 * `users` stays too, because those records point at it, but it is emptied and
 * locked: no name, email, phone or way to sign in. Without such records the row goes.
 */
class AccountDeletion
{
    public const PASSWORD = 'password';

    public const CODE = 'code';

    /** An old social account without an email. There is nowhere to send a code. */
    public const NONE = 'none';

    public function __construct(
        private AccountDeletionCode $codes,
        private WalletTopupService $topups,
        private WalletRefundDesk $desk,
        private WalletLedger $ledger,
        private ListingShowService $listingShow,
        private TenderBidService $tenderBids,
    ) {}

    public function method(User $user): string
    {
        if (filled($user->password)) {
            return self::PASSWORD;
        }

        return filled($user->email) ? self::CODE : self::NONE;
    }

    /**
     * What the person is told before they confirm.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $plan = $this->desk->closingPlan($user);

        return [
            'method' => $this->method($user),
            'email' => $user->email,
            'blocked' => $user->isAdmin() ? __('messages.account_delete_admin') : null,
            'company' => $user->company?->name,
            'listings_count' => $user->listings()->count(),
            'refund_label' => $plan['refund_cents'] > 0 ? Money::euros($plan['refund_cents']) : null,
            'lost_label' => $plan['lost_cents'] > 0 ? Money::euros($plan['lost_cents']) : null,
            'keeps_invoices' => $this->hasMoneyRecords($user),
        ];
    }

    public function sendCode(User $user): void
    {
        $this->refuseAdmin($user);
        abort_unless(filled($user->email), 422);

        try {
            $this->codes->send($user->email);
        } catch (\Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['code' => __('messages.login_code_send_failed')]);
        }
    }

    /** @param  array{password?: mixed, code?: mixed}  $proof */
    public function confirm(User $user, array $proof): void
    {
        $this->refuseAdmin($user);
        $password = $proof['password'] ?? null;
        $code = $proof['code'] ?? null;

        match ($this->method($user)) {
            self::PASSWORD => is_string($password) && Hash::check($password, $user->password)
                ?: throw ValidationException::withMessages(['password' => __('messages.account_delete_password_wrong')]),
            self::CODE => is_string($code) && $this->codes->verify($user->email, $code)
                ?: throw ValidationException::withMessages(['code' => __('messages.login_code_invalid')]),
            self::NONE => true,
        };

        $this->delete($user);
    }

    public function delete(User $account): void
    {
        $this->refuseAdmin($account);
        $email = (string) $account->email;
        $locale = $account->preferredLocale();

        // Money first. If Stripe doesn't answer, this stops before anything is deleted.
        try {
            $this->topups->settleOpen($account);
        } catch (\Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['account' => __('messages.account_delete_payment_open')]);
        }

        $plan = $this->desk->closingPlan($account->refresh());

        foreach ($plan['invoices'] as $invoice) {
            $this->desk->withdraw($invoice);
        }

        // Bidders get the usual notice while the ad still exists.
        Listing::query()->where('user_id', $account->id)->get()->each(fn (Listing $listing) => $listing->stopOpenAuction());

        $files = [];
        $keeps = DB::transaction(function () use ($account, &$files) {
            $user = User::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $this->closeBalance($user);
            $this->removeBids($user);
            $this->removeTenders($user, $files);
            $this->removeConversations($user, $files);
            $this->removeListings($user, $files);
            $this->removeCompany($user, $files);
            $this->removeCampaigns($user, $files);
            $this->removePersonal($user);

            $avatar = $user->avatar;
            $files[] = fn () => $this->deletePublic($avatar);

            if (! $this->hasMoneyRecords($user)) {
                $user->delete();

                return false;
            }

            $this->emptyRow($user);

            return true;
        });

        foreach ($files as $delete) {
            try {
                $delete();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        Cache::increment('listings-grid-version');

        if ($email !== '') {
            try {
                Mail::to($email)->locale($locale)->send(new AccountDeletedMail($keeps, $plan['refund_cents']));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    private function refuseAdmin(User $user): void
    {
        if ($user->isAdmin()) {
            throw ValidationException::withMessages(['account' => __('messages.account_delete_admin')]);
        }
    }

    private function hasMoneyRecords(User $user): bool
    {
        return Invoice::query()->where('user_id', $user->id)->exists()
            || WalletTopup::query()->where('user_id', $user->id)->exists()
            || WalletTransaction::query()->where('user_id', $user->id)->exists()
            || WalletRefund::query()->where('user_id', $user->id)->exists();
    }

    /** Money on hold stays, because a refund or a bank dispute still needs it. */
    private function closeBalance(User $user): void
    {
        $left = (int) $user->wallet_balance_cents - (int) $user->wallet_hold_cents;

        if ($left > 0) {
            $this->ledger->debit($user, $left, WalletTransaction::ACCOUNT_DELETED, 'Изтрит профил, неизползван остатък');
        }
    }

    private function removeBids(User $user): void
    {
        $listings = Listing::query()
            ->whereIn('id', ListingBid::query()->where('user_id', $user->id)->select('listing_id'))
            ->where('user_id', '!=', $user->id)
            ->lockForUpdate()
            ->get();
        ListingBid::query()->where('user_id', $user->id)->delete();

        // The price of an auction follows the highest bid that is left. A finished deal keeps its price.
        foreach ($listings as $listing) {
            if ($listing->accepted_bid_id === null) {
                $price = max((int) $listing->auction_start_price, (int) $listing->bids()->max('amount'));
                Listing::withoutTimestamps(fn () => $listing->update(['price' => $price]));
            }

            $this->listingShow->forget($listing);
        }

        $this->tenderBids->removeAllOf($user);
    }

    /** @param  list<Closure>  $files */
    private function removeTenders(User $user, array &$files): void
    {
        foreach (Tender::query()->where('user_id', $user->id)->with('images')->get() as $tender) {
            foreach ($tender->images as $image) {
                $files[] = fn () => $image->deleteFiles();
            }

            $tender->delete();
        }
    }

    /**
     * Chats go for both sides, because half a chat still shows what the person wrote.
     *
     * @param  list<Closure>  $files
     */
    private function removeConversations(User $user, array &$files): void
    {
        $ids = Conversation::query()
            ->where('buyer_id', $user->id)
            ->orWhere('seller_id', $user->id)
            ->pluck('id');
        $paths = MessageAttachment::query()
            ->whereIn('message_id', Message::query()->whereIn('conversation_id', $ids)->select('id'))
            ->pluck('path')
            ->all();
        $files[] = fn () => Storage::disk('public')->delete($paths);

        Conversation::query()->whereIn('id', $ids)->delete();
    }

    /** @param  list<Closure>  $files */
    private function removeListings(User $user, array &$files): void
    {
        foreach (Listing::query()->where('user_id', $user->id)->with('images')->get() as $listing) {
            foreach ($listing->images as $image) {
                $files[] = fn () => $image->deleteFiles();
            }

            $files[] = fn () => $this->listingShow->forget($listing);
            $listing->delete();
        }
    }

    /** @param  list<Closure>  $files */
    private function removeCompany(User $user, array &$files): void
    {
        $company = $user->company()->first();

        if (! $company) {
            return;
        }

        $files[] = fn () => $this->deletePublic($company->logo);
        $files[] = fn () => $this->deletePublic($company->cover_image);
        $company->delete();
    }

    /** @param  list<Closure>  $files */
    private function removeCampaigns(User $user, array &$files): void
    {
        foreach (AdCampaign::query()->where('user_id', $user->id)->get() as $campaign) {
            $files[] = fn () => $this->deletePublic($campaign->desktop_image_path);
            $files[] = fn () => $this->deletePublic($campaign->mobile_image_path);
            $files[] = fn () => $this->deletePublic($campaign->pending_desktop_image_path);
            $files[] = fn () => $this->deletePublic($campaign->pending_mobile_image_path);
            $campaign->delete();
        }
    }

    private function removePersonal(User $user): void
    {
        $email = mb_strtolower((string) $user->email);

        foreach (['social_accounts', 'saved_searches', 'favorite_listings', 'search_histories', 'recently_viewed_listings', 'listing_inquiries', 'role_user', 'sessions', 'email_consents'] as $table) {
            DB::table($table)->where('user_id', $user->id)->delete();
        }

        foreach (['listing_reports', 'product_events'] as $table) {
            DB::table($table)->where('user_id', $user->id)->update(['user_id' => null]);
        }

        BillingProfile::query()->where('user_id', $user->id)->delete();
        $user->tokens()->delete();

        DB::table('company_members')
            ->where('user_id', $user->id)
            ->when($email !== '', fn ($query) => $query->orWhereRaw('lower(email) = ?', [$email]))
            ->delete();

        if ($email !== '') {
            ContactMessage::query()->whereRaw('lower(email) = ?', [$email])->delete();
        }
    }

    /** Suspended as well, so a session that is still open on another device ends too. */
    private function emptyRow(User $user): void
    {
        $user->forceFill([
            'name' => 'Изтрит профил '.$user->id,
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
            'remember_token' => null,
            'phone' => null,
            'avatar' => null,
            'subscribe_price_digest' => false,
            'subscribe_new_listings_digest' => false,
            'subscribe_news' => false,
            'notify_favorites' => false,
            'notify_listing_tips' => false,
            'tender_rules_accepted_at' => null,
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'suspended_at' => now(),
            'suspension_reason' => null,
            'suspended_by' => null,
            'account_deleted_at' => now(),
        ])->save();
    }

    private function deletePublic(?string $path): void
    {
        if (filled($path) && ! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
            Storage::disk('public')->delete($path);
        }
    }
}
