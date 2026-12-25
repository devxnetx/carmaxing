<?php

namespace App\Services;

use App\Models\Listing;
use App\Support\GeoCatalog;
use App\Support\LocationCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListingSearchService
{
    private const GRID_IMAGE_LIMIT = 4;

    public function search(Request $request, ?int $perPage = null): LengthAwarePaginator
    {
        $query = Listing::query()
            ->with($this->gridRelations())
            ->withCount('images')
            ->inMarket();

        $this->applyFilters($query, $request);

        $sort = $request->input('sort', 'newest');

        match ($sort) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'year_desc' => $query->orderByDesc('year'),
            'mileage_asc' => $query->orderBy('mileage'),
            default => $query->orderByDesc('published_at'),
        };

        return $query
            ->paginate($perPage ?? 24, ['*'], 'page', max(1, $request->integer('page', 1)))
            ->withQueryString();
    }

    /**
     * Paid ads that match this brand or model search. The website and the app
     * repeat them at the top of every page, and the same ads stay in the normal list.
     *
     * @return Collection<int, Listing>
     */
    public function pinnedPromotions(Request $request): Collection
    {
        if (! SearchMakeFilter::hasMakeFilter($request)) {
            return collect();
        }

        $query = Listing::query()
            ->with($this->gridRelations())
            ->withCount('images')
            ->inMarket()
            ->whereHas('promotions', fn ($query) => $query->active());

        $this->applyFilters($query, $request);

        return $query->get()->sort(function (Listing $left, Listing $right) {
            $byPriority = ($right->activePromotion?->priority <=> $left->activePromotion?->priority);

            return $byPriority !== 0
                ? $byPriority
                : ($right->activePromotion?->id <=> $left->activePromotion?->id);
        })->values();
    }

    public function count(Request $request): int
    {
        $query = Listing::query()->inMarket();
        $this->applyFilters($query, $request);

        return $query->count();
    }

    public function applyFilters(Builder $query, Request $request): void
    {
        SearchMakeFilter::apply($query, $request);

        if ($request->filled('year_from')) {
            $query->where('year', '>=', $request->integer('year_from'));
        }

        if ($request->filled('year_to')) {
            $query->where('year', '<=', $request->integer('year_to'));
        }

        if ($request->filled('price_from')) {
            $query->where('price', '>=', $request->integer('price_from'));
        }

        if ($request->filled('price_to')) {
            $query->where('price', '<=', $request->integer('price_to'));
        }

        if ($request->filled('mileage_from')) {
            $query->where('mileage', '>=', $request->integer('mileage_from'));
        }

        if ($request->filled('mileage_to')) {
            $query->where('mileage', '<=', $request->integer('mileage_to'));
        }

        if ($request->filled('fuel_type')) {
            $query->whereIn('fuel_type', (array) $request->input('fuel_type'));
        }

        if ($request->filled('transmission')) {
            $query->whereIn('transmission', (array) $request->input('transmission'));
        }

        if ($request->filled('drivetrain')) {
            $query->whereIn('drivetrain', (array) $request->input('drivetrain'));
        }

        if ($request->filled('body_type')) {
            $query->whereIn('body_type', (array) $request->input('body_type'));
        }

        $this->applyLocationFilters($query, $request);

        if ($request->filled('engine_power_from')) {
            $query->where('engine_power_hp', '>=', $request->integer('engine_power_from'));
        }

        if ($request->filled('engine_power_to')) {
            $query->where('engine_power_hp', '<=', $request->integer('engine_power_to'));
        }

        if ($request->filled('euro_standard')) {
            $query->whereIn('euro_standard', (array) $request->input('euro_standard'));
        }

        if ($request->filled('doors')) {
            $query->whereIn('doors', array_map('intval', (array) $request->input('doors')));
        }

        if ($request->filled('seats')) {
            $query->whereIn('seats', array_map('intval', (array) $request->input('seats')));
        }

        $this->applyPricingTypeFilter($query, $request);

        if ($request->boolean('price_negotiable')) {
            $query->where('price_negotiable', true);
        }

        if ($request->boolean('has_vin')) {
            $query->where('has_vin', true);
        }

        if ($request->boolean('has_video')) {
            $query->whereNotNull('video_url')->where('video_url', '!=', '');
        }

        $featureIds = array_values(array_unique(array_map('intval', (array) $request->input('features', []))));

        if ($featureIds !== []) {
            $query->whereIn($query->qualifyColumn('id'), function ($sub) use ($featureIds) {
                $sub->select('listing_id')
                    ->from('listing_feature')
                    ->whereIn('vehicle_feature_id', $featureIds)
                    ->groupBy('listing_id')
                    ->havingRaw('COUNT(DISTINCT vehicle_feature_id) = ?', [count($featureIds)]);
            });
        }

        if ($request->filled('q')) {
            $words = preg_split('/\s+/u', trim((string) $request->input('q')), 6, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($words as $word) {
                $term = '%'.$word.'%';
                $query->where(function ($q) use ($term) {
                    $q->where('title', 'like', $term)
                        ->orWhere('car_variant', 'like', $term)
                        ->orWhere('ad_name', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('brand', fn ($brand) => $brand->where('name', 'like', $term))
                        ->orWhereHas('model', fn ($model) => $model->where('name', 'like', $term)
                            ->orWhereHas('parent', fn ($parent) => $parent->where('name', 'like', $term)));
                });
            }
        }
    }

    private function applyPricingTypeFilter(Builder $query, Request $request): void
    {
        $type = (string) $request->input('pricing_type', '');

        if ($type === 'negotiable') {
            $query->where(function (Builder $inner) {
                $inner->where('pricing_type', 'negotiable')
                    ->orWhere('price_negotiable', true)
                    ->orWhere('price_on_request', true);
            });

            return;
        }

        if ($type === 'priced') {
            $query->where('price_on_request', false)
                ->where('price', '>', 0)
                ->where(function (Builder $inner) {
                    $inner->whereNull('pricing_type')->orWhere('pricing_type', 'fixed');
                });

            return;
        }

        if ($type === 'auction') {
            $query->where('pricing_type', 'auction')
                ->whereNull('accepted_bid_id')
                ->where('auction_ends_at', '>', now());
        }
    }

    private function applyLocationFilters(Builder $query, Request $request): void
    {
        $locationType = $request->input('location_type');

        if ($locationType === 'abroad') {
            if ($request->filled('country_code')) {
                $query->where('country_code', strtoupper((string) $request->input('country_code')));
            } else {
                $query->whereNotNull('country_code')
                    ->where('country_code', '!=', LocationCatalog::BULGARIA_CODE);
            }

            return;
        }

        if ($locationType === 'bg' || (! $locationType && ($request->filled('region_id') || $request->filled('city')))) {
            $query->where(function (Builder $q) {
                $q->whereNull('country_code')
                    ->orWhere('country_code', LocationCatalog::BULGARIA_CODE);
            });
        }

        if ($request->filled('region_id')) {
            $query->where('region_id', $request->integer('region_id'));
        }

        if ($request->filled('city')) {
            $query->where('city', $request->input('city'));
        }

        $this->applyRadiusFilter($query, $request);
    }

    private function applyRadiusFilter(Builder $query, Request $request): void
    {
        if (! $request->filled('map_lat') || ! $request->filled('map_lng')) {
            return;
        }

        $lat = (float) $request->input('map_lat');
        $lng = (float) $request->input('map_lng');
        $radiusKm = max(5, min(500, $request->integer('radius_km', 50)));

        $haversine = GeoCatalog::haversineSql('listings.latitude', 'listings.longitude', $lat, $lng);

        $query
            ->whereNotNull('listings.latitude')
            ->whereNotNull('listings.longitude')
            ->whereRaw("{$haversine} <= ?", [$radiusKm]);
    }

    /** @return Collection<int, array{id: int, lat: float, lng: float, title: string, price: ?int, price_on_request: bool, url: string}> */
    public function mapMarkers(Request $request, int $limit = 200): Collection
    {
        $query = Listing::query()
            ->select(['id', 'slug', 'title', 'price', 'price_on_request', 'latitude', 'longitude', 'brand_id', 'model_id', 'car_variant', 'ad_name'])
            ->with(['brand', 'model.parent'])
            ->inMarket()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        $this->applyFilters($query, $request);

        return $query
            ->limit($limit)
            ->get()
            ->map(fn (Listing $listing) => [
                'id' => $listing->id,
                'lat' => (float) $listing->latitude,
                'lng' => (float) $listing->longitude,
                'title' => $listing->composeDisplayTitle(),
                'price' => $listing->price_on_request ? null : (int) $listing->price,
                'price_on_request' => $listing->price_on_request,
                'url' => route('listings.show', $listing),
            ]);
    }

    /** @return array<int|string, mixed> */
    public function gridEagerLoads(): array
    {
        return $this->gridRelations();
    }

    /** @return array<int|string, mixed> */
    private function gridRelations(): array
    {
        return [
            'brand',
            'model.parent',
            'region',
            'images' => fn ($q) => $q->orderBy('sort_order')->limit(self::GRID_IMAGE_LIMIT),
            'company',
            'user',
            'features',
            'activePromotion',
        ];
    }
}
