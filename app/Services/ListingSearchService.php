<?php

namespace App\Services;

use App\Enums\SearchScope;
use App\Models\Listing;
use App\Models\ListingPart;
use App\Support\CarParts;
use App\Support\GeoCatalog;
use App\Support\ListingFields;
use App\Support\LocationCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ListingSearchService
{
    private const GRID_IMAGE_LIMIT = 4;

    public function search(Request $request, ?int $perPage = null, SearchScope $scope = SearchScope::Listings): LengthAwarePaginator
    {
        $query = $this->matching($request, $scope)
            ->with($this->gridRelations())
            ->withCount('images');

        $this->sortByPartPrice($query, $request, $scope);
        $query->sortedFor($request->input('sort', 'newest'));

        return $query
            ->paginate(
                $perPage ?? 24,
                ['*'],
                'page',
                max(1, $request->integer('page', 1)),
                $this->cachedTotal($scope === SearchScope::Parts ? 'parts' : 'search', $request, $query),
            )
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
        return $this->matching($request)->count();
    }

    /** Every ad on the results page of this search, in no order. */
    public function matching(Request $request, SearchScope $scope = SearchScope::Listings): Builder
    {
        $query = $scope === SearchScope::Parts ? Listing::query()->partsInMarket() : Listing::query()->inMarket();
        $this->applyFilters($query, $request);

        if ($scope === SearchScope::Parts) {
            $this->applyPartFilters($query, $request);
        }

        return $query;
    }

    /** The part a buyer looks for, or null when the address names none that we know. */
    public static function wantedPart(Request $request): ?string
    {
        $part = $request->input('part');

        return CarParts::known($part) ? $part : null;
    }

    /**
     * The versions that the cars for parts of this search have, to narrow it further.
     *
     * @return list<string>
     */
    public function partModifications(Request $request): array
    {
        if (! $request->filled('model_id')) {
            return [];
        }

        $others = $request->duplicate($request->except('modification'));

        return $this->matching($others, SearchScope::Parts)
            ->whereNotNull('modification_name')
            ->distinct()
            ->orderBy('modification_name')
            ->pluck('modification_name')
            ->all();
    }

    private function applyPartFilters(Builder $query, Request $request): void
    {
        if ($part = self::wantedPart($request)) {
            $query->whereHas('parts', fn (Builder $parts) => $parts->available()->where('part', $part));
        }

        if ($modification = $this->textInput($request, 'modification')) {
            $query->where('modification_name', $modification);
        }

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->integer('company_id'));
        }
    }

    /** With a part picked, the price is the one of the part. Parts without a price come last. */
    private function sortByPartPrice(Builder $query, Request $request, SearchScope $scope): void
    {
        $direction = ['price_asc' => 'asc', 'price_desc' => 'desc'][$this->textInput($request, 'sort') ?? ''] ?? null;
        $part = self::wantedPart($request);

        if ($scope !== SearchScope::Parts || ! $part || ! $direction) {
            return;
        }

        $price = ListingPart::query()->select('price')->whereColumn('listing_id', 'listings.id')->where('part', $part);

        $query->orderByRaw('('.$price->toSql().') is null', $price->getBindings())->orderBy($price, $direction);
    }

    public function applyFilters(Builder $query, Request $request): void
    {
        SearchMakeFilter::apply($query, $request);

        SearchFilterHelper::applyRange($query, $request, 'year', 'year');
        $this->applyPriceRange($query, $request);
        SearchFilterHelper::applyRange($query, $request, 'mileage', 'mileage');

        $this->whereAllowed($query, 'fuel_type', $request->input('fuel_type'), ListingFields::FUELS);
        $this->whereAllowed($query, 'transmission', $request->input('transmission'), ListingFields::TRANSMISSIONS);
        $this->whereAllowed($query, 'drivetrain', $request->input('drivetrain'), ListingFields::DRIVETRAINS);
        $this->whereAllowed($query, 'body_type', $request->input('body_type'), ListingFields::BODIES);

        $this->applyLocationFilters($query, $request);

        SearchFilterHelper::applyRange($query, $request, 'engine_power', 'engine_power_hp');

        $this->whereAllowed($query, 'euro_standard', $request->input('euro_standard'), ListingFields::EUROS);

        if ($request->filled('doors')) {
            $query->whereIn('doors', array_map('intval', (array) $request->input('doors')));
        }

        if ($request->filled('seats')) {
            $query->whereIn('seats', array_map('intval', (array) $request->input('seats')));
        }

        $this->applyPricingTypeFilter($query, $request);

        if ($request->boolean('price_negotiable')) {
            $query->withPrice()->where('price_negotiable', true);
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

        $wordsQuery = $this->textInput($request, 'q');

        if ($wordsQuery !== null) {
            $words = preg_split('/\s+/u', trim($wordsQuery), 6, PREG_SPLIT_NO_EMPTY) ?: [];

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

    /** A minimum or a maximum price leaves out the ads without a price, unless the buyer asks for them too. */
    private function applyPriceRange(Builder $query, Request $request): void
    {
        [$from, $to] = SearchFilterHelper::range($request, 'price');

        if (($from === null && $to === null) || $request->input('pricing_type') === 'negotiable') {
            return;
        }

        $query->where(function (Builder $prices) use ($request) {
            $prices->where(function (Builder $priced) use ($request) {
                $priced->withPrice();
                SearchFilterHelper::applyRange($priced, $request, 'price', 'price');
            });

            if ($request->boolean('include_unpriced')) {
                $prices->orWhereNot(fn (Builder $unpriced) => $unpriced->withPrice());
            }
        });
    }

    private function applyPricingTypeFilter(Builder $query, Request $request): void
    {
        $type = $this->textInput($request, 'pricing_type') ?? '';

        if ($type === 'negotiable') {
            $query->where(function (Builder $inner) {
                $inner->where('pricing_type', 'negotiable')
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
            $country = $this->textInput($request, 'country_code');

            if ($country !== null) {
                $query->where('country_code', strtoupper($country));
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

        $city = $this->textInput($request, 'city');

        if ($city !== null) {
            $query->where('city', $city);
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
            ->select(['id', 'slug', 'title', 'price', 'price_on_request', 'latitude', 'longitude', 'brand_id', 'model_id', 'custom_brand', 'custom_model', 'car_variant', 'ad_name'])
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

    /**
     * Page totals stay on the paginator so the result count and JSON-LD keep
     * working. The count itself is reused until a listing is saved.
     */
    public function cachedTotal(string $name, Request $request, Builder $query): int
    {
        $filters = $request->except('page');
        ksort($filters);
        $version = (int) Cache::get('listings-grid-version', 0);
        $key = 'grid-count:'.$version.':'.$name.':'.md5((string) json_encode($filters));

        return (int) Cache::remember($key, now()->addMinutes(5), function () use ($query) {
            $countQuery = clone $query;

            return (int) $countQuery->toBase()->getCountForPagination();
        });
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
            'latestPriceChange',
            'parts',
        ];
    }

    /** @param  array<string, string>|list<string>  $allowed */
    private function whereAllowed(Builder $query, string $column, mixed $value, array $allowed): void
    {
        $picked = ListingFields::onlyAllowed($value, $allowed);

        if ($picked !== []) {
            $query->whereIn($column, $picked);
        }
    }

    private function textInput(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
