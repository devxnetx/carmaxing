<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ListingShowService
{
    public function __construct(
        private MarketValueService $marketValue,
    ) {}

    /**
     * @return array{
     *     listing: Listing,
     *     similar: Collection,
     *     dealerListings: Collection,
     *     featureCategories: Collection,
     *     marketEstimate: ?array,
     *     latestPriceChange: ?ListingPriceChange
     * }
     */
    public function cachedShowData(Listing $listing): array
    {
        if ($listing->status === ListingStatus::Draft) {
            return $this->buildShowData($listing);
        }

        $locale = app()->getLocale();

        $data = Cache::remember(
            $this->cacheKey($listing->id, $locale),
            $this->ttlSeconds(),
            fn () => $this->buildShowData($listing),
        );

        $freshViews = Listing::query()->whereKey($listing->id)->value('views_count');
        $data['listing']->setAttribute('views_count', (int) $freshViews);
        $this->overlayCommerce($data['listing']);

        return $data;
    }

    private function overlayCommerce(Listing $listing): void
    {
        $fresh = Listing::query()->whereKey($listing->id)->first([
            'id',
            'price',
            'currency',
            'price_negotiable',
            'price_on_request',
            'pricing_type',
            'auction_start_price',
            'auction_ends_at',
            'accepted_bid_id',
            'expires_at',
        ]);

        if (! $fresh) {
            return;
        }

        foreach ([
            'price',
            'currency',
            'price_negotiable',
            'price_on_request',
            'pricing_type',
            'auction_start_price',
            'auction_ends_at',
            'accepted_bid_id',
            'expires_at',
        ] as $attribute) {
            $listing->setAttribute($attribute, $fresh->getAttribute($attribute));
        }
    }

    public function forget(Listing $listing): void
    {
        foreach (['bg', 'en'] as $locale) {
            Cache::forget($this->cacheKey($listing->id, $locale));
        }
    }

    private function cacheKey(int $listingId, string $locale): string
    {
        return "listing:show:{$listingId}:{$locale}";
    }

    private function ttlSeconds(): int
    {
        $hours = max(1, (int) config('listings.show_cache_ttl_hours', 1));

        return $hours * 3600;
    }

    /**
     * @return array{
     *     listing: Listing,
     *     similar: Collection,
     *     dealerListings: Collection,
     *     featureCategories: Collection,
     *     marketEstimate: ?array,
     *     latestPriceChange: ?ListingPriceChange
     * }
     */
    private function buildShowData(Listing $listing): array
    {
        $listing = Listing::query()
            ->whereKey($listing->id)
            ->with([
                'brand',
                'model.parent',
                'region',
                'images',
                'features.category',
                'parts',
                'user' => fn ($query) => $query->withCount([
                    'listings as listings_count' => fn ($q) => $q->inMarket(),
                ]),
                'priceChanges',
                'company' => fn ($query) => $query
                    ->with('region')
                    ->withCount([
                        'listings as listings_count' => fn ($q) => $q->inMarket(),
                    ]),
            ])
            ->firstOrFail();

        $featureCategories = $listing->features
            ->groupBy(fn ($feature) => $feature->category_id)
            ->map(function ($features) {
                $category = $features->first()->category;

                return (object) [
                    'name' => $category->name,
                    'sort_order' => $category->sort_order,
                    'features' => $features->sortBy('sort_order')->values(),
                ];
            })
            ->sortBy('sort_order')
            ->values();

        $dealerListings = $listing->company_id
            ? Listing::query()
                ->inMarketLike($listing)
                ->where('company_id', $listing->company_id)
                ->where('id', '!=', $listing->id)
                ->with(['brand', 'model.parent', 'images', 'region', 'features', 'company', 'latestPriceChange'])
                ->latest('published_at')
                ->limit(4)
                ->get()
            : collect();

        $similar = Listing::query()
            ->inMarketLike($listing)
            ->where('brand_id', $listing->brand_id)
            ->where('id', '!=', $listing->id)
            ->with(['brand', 'model.parent', 'images', 'region', 'features', 'company', 'latestPriceChange'])
            ->limit(4)
            ->get();

        return [
            'listing' => $listing,
            'similar' => $similar,
            'dealerListings' => $dealerListings,
            'featureCategories' => $featureCategories,
            'marketEstimate' => $this->marketValue->estimate($listing),
            'latestPriceChange' => $listing->priceChanges->first(),
        ];
    }
}
