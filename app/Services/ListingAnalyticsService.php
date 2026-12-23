<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ProductEvent;
use App\Models\User;
use Illuminate\Support\Collection;

class ListingAnalyticsService
{
    /** @return array{views: int, favorites: int, inquiries: int, phone_clicks: int, views_7: int, views_30: int, phone_7: int, phone_30: int, messages_7: int, messages_30: int} */
    public function statsFor(Listing $listing): array
    {
        $recent = $this->windows([$listing->id]);

        return [
            'views' => (int) $listing->views_count,
            'favorites' => $listing->favorites()->count(),
            'inquiries' => (int) $listing->inquiries_count,
            'phone_clicks' => (int) $listing->phone_clicks_count,
            ...$recent[$listing->id],
        ];
    }

    /**
     * Desktop filters: active, sold (sold and archived, so restore stays reachable), auction, negotiable.
     *
     * @return Collection<int, array{listing: Listing, stats: array}>
     */
    public function statsForUser(User $user, string $tab = 'active', ?int $companyId = null, bool $personalOnly = false, ?string $desktopFilter = null): Collection
    {
        $query = $user->listings()
            ->with(['brand', 'model.parent', 'images', 'activePromotion'])
            ->withCount('favorites')
            ->latest();

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        } elseif ($personalOnly) {
            $query->whereNull('company_id');
        }

        if ($desktopFilter === 'sold') {
            $query->whereIn('status', [ListingStatus::Archived, ListingStatus::Sold]);
        } elseif (in_array($desktopFilter, ['active', 'auction', 'negotiable'], true)) {
            $query->whereNotIn('status', [ListingStatus::Archived, ListingStatus::Sold]);
        } elseif ($tab === 'archived') {
            $query->whereIn('status', [ListingStatus::Archived, ListingStatus::Sold]);
        } else {
            $query->whereNotIn('status', [ListingStatus::Archived, ListingStatus::Sold]);
        }

        $listings = $query->get();

        if ($desktopFilter === 'auction') {
            $listings = $listings->filter(fn (Listing $listing) => $listing->isAuction())->values();
        } elseif ($desktopFilter === 'negotiable') {
            $listings = $listings->filter(fn (Listing $listing) => $listing->showsNegotiablePrice())->values();
        }

        $recent = $this->windows($listings->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $listings->map(fn (Listing $listing) => [
            'listing' => $listing,
            'stats' => [
                'views' => (int) $listing->views_count,
                'favorites' => (int) $listing->favorites_count,
                'inquiries' => (int) $listing->inquiries_count,
                'phone_clicks' => (int) $listing->phone_clicks_count,
                ...$recent[(int) $listing->id],
            ],
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{views_7: int, views_30: int, phone_7: int, phone_30: int, messages_7: int, messages_30: int}>
     */
    public function windows(array $ids): array
    {
        $blank = [
            'views_7' => 0,
            'views_30' => 0,
            'phone_7' => 0,
            'phone_30' => 0,
            'messages_7' => 0,
            'messages_30' => 0,
        ];
        $out = [];

        foreach ($ids as $id) {
            $out[(int) $id] = $blank;
        }

        if ($ids === []) {
            return $out;
        }

        $since = now()->subDays(29)->toDateString();
        $day7 = now()->subDays(6)->toDateString();
        $rows = ProductEvent::query()
            ->whereIn('listing_id', $ids)
            ->whereIn('name', [ProductEvents::LISTING_VIEW, ProductEvents::PHONE, ProductEvents::MESSAGE])
            ->where('occurred_on', '>=', $since)
            ->get(['listing_id', 'name', 'occurred_on']);

        foreach ($rows as $row) {
            $id = (int) $row->listing_id;
            $key30 = match ($row->name) {
                ProductEvents::PHONE => 'phone_30',
                ProductEvents::MESSAGE => 'messages_30',
                default => 'views_30',
            };
            $key7 = str_replace('_30', '_7', $key30);
            $out[$id][$key30]++;
            $day = $row->occurred_on?->toDateString();

            if ($day !== null && $day >= $day7) {
                $out[$id][$key7]++;
            }
        }

        return $out;
    }
}
