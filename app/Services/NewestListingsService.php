<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class NewestListingsService
{
    public function __construct(
        private ListingSearchService $listingSearch,
    ) {}

    public function recentWindowDays(): int
    {
        return (int) config('listings.newest_cars_days', 2);
    }

    public function usesRecentWindow(): bool
    {
        return $this->recentQuery()->exists();
    }

    public function paginate(Request $request, int $perPage = 24): LengthAwarePaginator
    {
        $query = $this->baseQuery()
            ->with($this->listingSearch->gridEagerLoads())
            ->withCount('images');

        return $query
            ->paginate($perPage, ['*'], 'page', null, $this->listingSearch->cachedTotal('newest', $request, $query))
            ->withQueryString();
    }

    /** @return Collection<int, Listing> */
    public function preview(int $limit = 12): Collection
    {
        return $this->baseQuery()
            ->with($this->listingSearch->gridEagerLoads())
            ->withCount('images')
            ->limit($limit)
            ->get();
    }

    /**
     * Home rail: at most 8 active boosts, then the latest other ads until 16.
     *
     * @return Collection<int, Listing>
     */
    public function homeRail(int $limit = 16, int $boostCap = 8): Collection
    {
        $with = $this->listingSearch->gridEagerLoads();
        $boosted = Listing::query()
            ->inMarket()
            ->whereHas('activePromotion')
            ->with($with)
            ->withCount('images')
            ->get()
            ->sortByDesc(fn (Listing $listing) => [
                (int) ($listing->activePromotion->priority ?? 0),
                (int) ($listing->activePromotion->id ?? 0),
            ])
            ->take($boostCap)
            ->values();

        $latest = Listing::query()
            ->inMarket()
            ->whereNotIn('id', $boosted->pluck('id'))
            ->with($with)
            ->withCount('images')
            ->orderByDesc('published_at')
            ->limit(max(0, $limit - $boosted->count()))
            ->get();

        return $boosted->concat($latest)->values();
    }

    private function baseQuery(): Builder
    {
        return $this->usesRecentWindow()
            ? $this->recentQuery()->orderByDesc('published_at')
            : Listing::query()->inMarket()->orderByDesc('published_at');
    }

    private function recentQuery(): Builder
    {
        return Listing::query()
            ->inMarket()
            ->where('published_at', '>=', now()->subDays($this->recentWindowDays()));
    }
}
