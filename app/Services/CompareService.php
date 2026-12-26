<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CompareService
{
    private const MAX = 4;

    private const SESSION_KEY = 'compare_listing_ids';

    /** @return list<int> */
    public function ids(Request $request): array
    {
        return array_values(array_unique(array_map('intval', (array) $request->session()->get(self::SESSION_KEY, []))));
    }

    /** With four cars picked, the one picked first makes room. Returns whether that happened. */
    public function add(Request $request, int $listingId): bool
    {
        $ids = $this->ids($request);

        if (! in_array($listingId, $ids, true)) {
            $ids[] = $listingId;
        }

        $full = count($ids) > self::MAX;
        $request->session()->put(self::SESSION_KEY, array_slice($ids, -self::MAX));

        return $full;
    }

    public function remove(Request $request, int $listingId): void
    {
        $ids = array_values(array_filter($this->ids($request), fn (int $id) => $id !== $listingId));
        $request->session()->put(self::SESSION_KEY, $ids);
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * The picked cars. Ads that were deleted leave the list, so that the counter stays right.
     *
     * @return Collection<int, Listing>
     */
    public function listings(Request $request): Collection
    {
        $listings = $this->find($this->ids($request));
        $request->session()->put(self::SESSION_KEY, $listings->pluck('id')->all());

        return $listings;
    }

    /**
     * Sold and archived cars stay, with "available" set to false. Their pages are public as well.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Listing>
     */
    public function find(array $ids): Collection
    {
        $ids = array_slice(array_values(array_unique($ids)), 0, self::MAX);

        if ($ids === []) {
            return collect();
        }

        return Listing::query()
            ->with(['brand', 'model.parent', 'region', 'images', 'features.category', 'company', 'user', 'acceptedBid'])
            ->whereIn('id', $ids)
            ->where('for_parts', false)
            ->whereIn('status', [ListingStatus::Published, ListingStatus::Archived, ListingStatus::Sold])
            ->get()
            ->reject(fn (Listing $listing) => $listing->sellerSuspended())
            ->sortBy(fn (Listing $listing) => array_search($listing->id, $ids, true))
            ->values();
    }
}
