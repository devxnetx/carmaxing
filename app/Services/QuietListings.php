<?php

namespace App\Services;

use App\Mail\QuietListingMail;
use App\Models\Listing;
use App\Models\Message;
use App\Models\ProductEvent;
use App\Services\Emails\EmailPreferences;
use Illuminate\Support\Facades\Mail;

class QuietListings
{
    public function sendDue(): int
    {
        $sent = 0;

        Listing::query()
            ->with('user')
            ->inMarket()
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now()->subDays(21))
            ->whereNull('quiet_mail_sent_at')
            ->whereHas('user', fn ($user) => $user->where(EmailPreferences::COLUMNS[EmailPreferences::LISTING_TIPS], true))
            ->where(function ($query) {
                $query->where('pricing_type', '!=', 'auction')
                    ->orWhereNotNull('accepted_bid_id')
                    ->orWhereNull('auction_ends_at')
                    ->orWhere('auction_ends_at', '<=', now());
            })
            ->eachById(function (Listing $listing) use (&$sent) {
                if ($this->recentlyContacted($listing)) {
                    return;
                }

                $claimed = Listing::query()
                    ->whereKey($listing->id)
                    ->whereNull('quiet_mail_sent_at')
                    ->toBase()->update(['quiet_mail_sent_at' => now()]);

                if ($claimed !== 1) {
                    return;
                }

                $user = $listing->user;

                if (! $user?->email) {
                    return;
                }

                try {
                    Mail::to($user)->locale($user->locale ?: 'bg')->send(new QuietListingMail($listing->fresh(), $user));
                    $sent++;
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });

        return $sent;
    }

    private function recentlyContacted(Listing $listing): bool
    {
        $since = now()->subDays(14);

        $event = ProductEvent::query()
            ->where('listing_id', $listing->id)
            ->whereIn('name', [ProductEvents::PHONE, ProductEvents::MESSAGE])
            ->where('occurred_on', '>=', $since->toDateString())
            ->exists();

        if ($event) {
            return true;
        }

        return Message::query()
            ->where('created_at', '>=', $since)
            ->where('user_id', '!=', $listing->user_id)
            ->whereHas('conversation', fn ($query) => $query->where('listing_id', $listing->id))
            ->exists();
    }
}
