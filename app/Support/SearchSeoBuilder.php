<?php

namespace App\Support;

use App\Enums\SearchScope;
use App\Models\Region;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Services\ListingSearchService;
use App\Services\SearchFilterHelper;
use App\Services\SearchMakeFilter;
use App\Services\SearchModelFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SearchSeoBuilder
{
    public function fromRequest(Request $request, int $resultCount = 0): array
    {
        $vehicleLabel = $this->vehicleLabel($request);
        $locationSuffix = $this->locationSuffix($request);
        $heading = $vehicleLabel
            ? __('messages.seo_search_heading', ['label' => $vehicleLabel])
            : __('messages.seo_search_heading_generic');

        if ($locationSuffix) {
            $heading .= ' '.$locationSuffix;
        }

        $title = __('messages.seo_search_title', [
            'heading' => $heading,
            'app' => config('app.name'),
        ]);

        $description = __('messages.seo_search_description', [
            'label' => $vehicleLabel ?: __('messages.seo_search_heading_generic'),
            'count' => number_format($resultCount),
            'app' => config('app.name'),
        ]);

        return [
            'heading' => $heading,
            'title' => $title,
            'description' => $description,
            'vehicle_label' => $vehicleLabel,
            'breadcrumbs' => $this->breadcrumbs($request, $vehicleLabel),
            'canonical' => $this->canonicalUrl($request),
        ];
    }

    public function searchLabel(Request $request): string
    {
        $parts = array_values(array_filter([
            $this->vehicleLabel($request) ?? $this->pickedVehicles($request),
            is_string($request->input('q')) ? trim($request->input('q')) : null,
            ...$this->partLabels($request),
            ...$this->optionLabels($request),
            $this->priceYearSuffix($request),
            $this->rangeLabel($request, 'mileage', __('messages.km')),
            $this->rangeLabel($request, 'engine_power', __('messages.hp')),
        ]));

        $place = $this->locationSuffix($request);

        // Bulgaria is the usual place, so it only names a search that has nothing else.
        if ($place && ($parts === [] || $place !== __('messages.seo_search_in_bulgaria'))) {
            $parts[] = $place;
        }

        return $parts !== []
            ? Str::limit(implode(' · ', $parts), 200)
            : __('messages.search_history_default_name');
    }

    /** @return list<string> */
    private function partLabels(Request $request): array
    {
        if ($request->input('scope') !== SearchScope::Parts->value) {
            return [];
        }

        $part = ListingSearchService::wantedPart($request);
        $modification = $request->input('modification');

        return array_values(array_filter([
            __('messages.search_scope_parts'),
            $part ? CarParts::name($part) : null,
            is_string($modification) ? $modification : null,
        ]));
    }

    /** @param  array<string, mixed>  $filters */
    public function labelForFilters(array $filters): string
    {
        return $this->searchLabel(Request::create(
            route('search'),
            'GET',
            app(SearchFilterHelper::class)->normalizeFilters($filters),
        ));
    }

    /** Several brands at once, which the search page sends without a brand_id. */
    private function pickedVehicles(Request $request): string
    {
        $series = VehicleModel::query()
            ->with('brand')
            ->whereIn('id', SearchModelFilter::idList($request->input('series_ids')))
            ->orderBy('name')
            ->get()
            ->map(fn (VehicleModel $model) => trim($model->brand?->name.' '.$model->name))
            ->all();

        $picks = array_map(
            fn (array $pick) => count($pick['modelIds']) > 3 ? [...$pick, 'all' => true] : $pick,
            SearchMakeFilter::present($request->except('series_ids'))['picks'],
        );

        return implode(' · ', array_filter([SearchMakeFilter::summary($picks), ...$series]));
    }

    /** @return list<string> */
    private function optionLabels(Request $request): array
    {
        $labels = [];

        foreach ([
            'fuel_type' => ListingFields::FUELS,
            'transmission' => ListingFields::TRANSMISSIONS,
            'drivetrain' => ListingFields::DRIVETRAINS,
            'body_type' => ListingFields::BODIES,
        ] as $key => $options) {
            foreach (ListingFields::onlyAllowed($request->input($key), $options) as $value) {
                $labels[] = __('messages.'.$options[$value]);
            }
        }

        foreach (ListingFields::onlyAllowed($request->input('euro_standard'), ListingFields::EUROS) as $value) {
            $labels[] = ListingPresenter::euroLabel($value);
        }

        foreach (['doors', 'seats'] as $key) {
            $values = array_filter(array_map('intval', (array) $request->input($key)));

            if ($values !== []) {
                $labels[] = __('messages.'.$key).': '.implode(', ', $values);
            }
        }

        foreach (['negotiable', 'priced', 'auction'] as $type) {
            if ($request->input('pricing_type') === $type) {
                $labels[] = __($type === 'negotiable' ? 'messages.search_no_price' : 'messages.pricing_'.$type);
            }
        }

        foreach (['include_unpriced' => 'search_include_unpriced', 'price_negotiable' => 'search_price_negotiable', 'has_vin' => 'has_vin_label', 'has_video' => 'has_video_label'] as $key => $text) {
            if ($request->boolean($key)) {
                $labels[] = __('messages.'.$text);
            }
        }

        $featureIds = array_filter(array_map('intval', (array) $request->input('features', [])));

        if ($featureIds !== []) {
            foreach (CatalogCache::featureCategories()->flatMap->features->whereIn('id', $featureIds) as $feature) {
                $labels[] = $feature->name;
            }
        }

        return array_values(array_unique($labels));
    }

    private function rangeLabel(Request $request, string $key, string $unit): ?string
    {
        [$from, $to] = SearchFilterHelper::range($request, $key);

        return match (true) {
            $from !== null && $to !== null => number_format($from).'–'.number_format($to).' '.$unit,
            $from !== null => __('messages.from').' '.number_format($from).' '.$unit,
            $to !== null => __('messages.to').' '.number_format($to).' '.$unit,
            default => null,
        };
    }

    public function vehicleLabel(Request $request): ?string
    {
        $brandId = $request->integer('brand_id') ?: null;

        if (! $brandId) {
            return null;
        }

        $brand = VehicleBrand::query()->find($brandId);

        if (! $brand) {
            return null;
        }

        $modelIds = $this->resolvedModelIds($request);

        if (count($modelIds) === 1) {
            $model = VehicleModel::query()->with('parent')->find($modelIds[0]);

            return $this->formatBrandModelLabel($brand->name, $model);
        }

        if (count($modelIds) > 1) {
            $models = VehicleModel::query()
                ->with('parent')
                ->whereIn('id', $modelIds)
                ->orderBy('name')
                ->get();

            return $this->formatMultipleModelsLabel($brand->name, $models);
        }

        $seriesIds = array_values(array_unique(array_map('intval', (array) $request->input('series_ids', []))));
        $seriesIds = array_filter($seriesIds);

        if (count($seriesIds) === 1) {
            $series = VehicleModel::query()->find($seriesIds[0]);

            return trim($brand->name.' '.($series?->name ?? ''));
        }

        if (count($seriesIds) > 1) {
            $names = VehicleModel::query()
                ->whereIn('id', $seriesIds)
                ->orderBy('name')
                ->pluck('name')
                ->take(3);

            if ($names->count() <= 2) {
                return trim($brand->name.' '.$names->join(', '));
            }
        }

        return $brand->name;
    }

    /** @return list<array{name: string, url: string}> */
    private function breadcrumbs(Request $request, ?string $vehicleLabel): array
    {
        $items = [
            ['name' => __('messages.home'), 'url' => route('home')],
            ['name' => __('messages.search'), 'url' => route('search')],
        ];

        $brandId = $request->integer('brand_id') ?: null;

        if (! $brandId) {
            return $items;
        }

        $brand = VehicleBrand::query()->find($brandId);

        if (! $brand) {
            return $items;
        }

        $brandUrl = route('search', ['brand_id' => $brand->id]);
        $items[] = ['name' => $brand->name, 'url' => $brandUrl];

        $modelIds = $this->resolvedModelIds($request);

        if (count($modelIds) === 1) {
            $model = VehicleModel::query()->with('parent')->find($modelIds[0]);

            if ($model) {
                $items[] = [
                    'name' => $this->formatModelName($model),
                    'url' => route('search', [
                        'brand_id' => $brand->id,
                        'model_id' => $model->id,
                    ]),
                ];
            }
        } elseif (count($modelIds) > 1 && $vehicleLabel) {
            $items[] = ['name' => $vehicleLabel, 'url' => $request->fullUrl()];
        } else {
            $seriesIds = array_values(array_unique(array_map('intval', (array) $request->input('series_ids', []))));
            $seriesIds = array_filter($seriesIds);

            if (count($seriesIds) === 1) {
                $series = VehicleModel::query()->find($seriesIds[0]);

                if ($series) {
                    $items[] = [
                        'name' => $series->name,
                        'url' => route('search', [
                            'brand_id' => $brand->id,
                            'series_ids' => [$series->id],
                        ]),
                    ];
                }
            } elseif ($vehicleLabel && $vehicleLabel !== $brand->name) {
                $items[] = ['name' => $vehicleLabel, 'url' => $request->fullUrl()];
            }
        }

        return $items;
    }

    private function priceYearSuffix(Request $request): ?string
    {
        [$from, $to] = SearchFilterHelper::range($request, 'year');

        $years = match (true) {
            $from !== null && $to !== null => $from.'–'.$to,
            $from !== null => __('messages.from').' '.$from,
            $to !== null => __('messages.to').' '.$to,
            default => null,
        };

        $parts = array_filter([$years, $this->rangeLabel($request, 'price', __('messages.eur'))]);

        return $parts !== [] ? implode(' · ', $parts) : null;
    }

    private function locationSuffix(Request $request): ?string
    {
        $countryCode = $request->input('country_code');
        $city = $request->input('city');

        if ($request->input('location_type') === 'abroad' && is_string($countryCode) && $countryCode !== '') {
            $country = LocationCatalog::countryName($countryCode);

            return $country ? __('messages.seo_search_in_country', ['country' => $country]) : null;
        }

        if ($request->input('location_type') === 'bg' || $request->filled('region_id') || (is_string($city) && $city !== '')) {
            if (is_string($city) && $city !== '') {
                return __('messages.seo_search_in_city', ['city' => $city]);
            }

            if ($request->filled('region_id')) {
                $region = Region::query()->find($request->integer('region_id'));

                return $region
                    ? __('messages.seo_search_in_region', ['region' => $region->name])
                    : null;
            }

            return __('messages.seo_search_in_bulgaria');
        }

        return null;
    }

    private function canonicalUrl(Request $request): string
    {
        $params = collect($request->query())
            ->except(['page', 'sort'])
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
            ->all();

        return app(SearchFilterHelper::class)->searchUrlFromFilters($params);
    }

    /** @return list<int> */
    private function resolvedModelIds(Request $request): array
    {
        if ($request->filled('model_ids')) {
            return array_values(array_unique(array_map('intval', (array) $request->input('model_ids'))));
        }

        if ($request->filled('model_id')) {
            return [$request->integer('model_id')];
        }

        return [];
    }

    private function formatBrandModelLabel(string $brandName, ?VehicleModel $model): string
    {
        if (! $model) {
            return $brandName;
        }

        return trim($brandName.' '.$this->formatModelName($model));
    }

    private function formatModelName(VehicleModel $model): string
    {
        if ($model->parent) {
            return trim($model->parent->name.' '.$model->name);
        }

        return $model->name;
    }

    /** @param Collection<int, VehicleModel> $models */
    private function formatMultipleModelsLabel(string $brandName, Collection $models): string
    {
        $names = $models
            ->map(fn (VehicleModel $model) => $this->formatModelName($model))
            ->unique()
            ->values();

        if ($names->count() <= 2) {
            return trim($brandName.' '.$names->join(', '));
        }

        return $brandName;
    }
}
