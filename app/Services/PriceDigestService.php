<?php

namespace App\Services;

use App\Mail\PriceDigestMail;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Services\Emails\BulkMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PriceDigestService
{
    /** @return Collection<int, ListingPriceChange> */
    public function changesForDay(?Carbon $day = null): Collection
    {
        $day ??= now('Europe/Sofia')->subDay();
        $start = $day->copy()->startOfDay()->utc();
        $end = $day->copy()->endOfDay()->utc();

        return ListingPriceChange::query()
            ->whereBetween('created_at', [$start, $end])
            ->whereHas('listing', fn ($listing) => $listing->inMarket())
            ->with(['listing.brand', 'listing.model.parent', 'listing.images'])
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (ListingPriceChange $change) => $change->listing !== null)
            ->values();
    }

    public function sendDue(): int
    {
        $changes = $this->changesForDay();

        if ($changes->isEmpty()) {
            return 0;
        }

        $sent = 0;

        User::query()
            ->where('subscribe_price_digest', true)
            ->whereNotNull('email')
            ->chunkById(50, function ($users) use ($changes, &$sent) {
                foreach ($users as $user) {
                    $sent += BulkMail::send($user, fn () => new PriceDigestMail($user, $changes)) ? 1 : 0;
                }
            });

        return $sent;
    }
}
