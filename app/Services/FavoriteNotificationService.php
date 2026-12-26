<?php

namespace App\Services;

use App\Mail\FavoriteListingArchivedMail;
use App\Mail\FavoriteListingPriceChangeMail;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Services\Emails\BulkMail;
use App\Services\Emails\EmailPreferences;
use Illuminate\Support\Collection;

class FavoriteNotificationService
{
    public function notifyArchived(Listing $listing): void
    {
        $listing->loadMissing(['brand', 'model.parent', 'images']);

        foreach ($this->favoritingUsers($listing) as $user) {
            BulkMail::send($user, fn () => new FavoriteListingArchivedMail($listing, $user));
        }
    }

    public function notifyPriceChange(Listing $listing, ListingPriceChange $change): void
    {
        $listing->loadMissing(['brand', 'model.parent', 'images']);

        foreach ($this->favoritingUsers($listing) as $user) {
            BulkMail::send($user, fn () => new FavoriteListingPriceChangeMail($listing, $change, $user));
        }
    }

    /** @return Collection<int, User> */
    private function favoritingUsers(Listing $listing): Collection
    {
        return User::query()
            ->whereHas('favorites', fn ($query) => $query->where('listing_id', $listing->id))
            ->where('id', '!=', $listing->user_id)
            ->where(EmailPreferences::COLUMNS[EmailPreferences::FAVORITES], true)
            ->whereNotNull('email')
            ->get();
    }
}
