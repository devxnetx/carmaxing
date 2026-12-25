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
     * The paid ads on the home page, the most expensive plan first.
     *
     * @return Collection<int, Listing>
     */
    public function homePromoted(int $limit = 8): Collection
    {
        return Listing::query()
            ->inMarket()
            ->whereHas('activePromotion')
            ->with($this->listingSearch->gridEagerLoads())
            ->withCount('images')
            ->get()
            ->sortByDesc(fn (Listing $listing) => [
                (int) ($listing->activePromotion->priority ?? 0),
                (int) ($listing->activePromotion->id ?? 0),
            ])
            ->take($limit)
            ->values();
    }

    /**
     * The newest ads by the date they were published, without the ones the page shows already.
     *
     * @param  Collection<int, Listing>  $shown
     * @return Collection<int, Listing>
     */
    public function homeNewest(Collection $shown, int $limit = 16): Collection
    {
        return Listing::query()
            ->inMarket()
            ->whereNotIn('id', $shown->pluck('id'))
            ->with($this->listingSearch->gridEagerLoads())
            ->withCount('images')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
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
