<?php

namespace App\Services;

use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SearchMakeFilter
{
    /**
     * Whole brands match every model. Specific models match on their own.
     * A single legacy brand_id still narrows model_ids with AND, which the app sends.
     */
    public static function apply(Builder $query, Request $request): void
    {
        $wholeBrandIds = self::wholeBrandIds($request);
        $modelIds = SearchModelFilter::resolveIds($request);

        if ($wholeBrandIds !== []) {
            $query->where(function (Builder $inner) use ($wholeBrandIds, $modelIds) {
                $inner->whereIn('brand_id', $wholeBrandIds);

                if ($modelIds !== []) {
                    $inner->orWhereIn('model_id', $modelIds);
                }
            });

            return;
        }

        if ($brandId = $request->integer('brand_id')) {
            $query->where('brand_id', $brandId);
        }

        if ($modelIds !== []) {
            $query->whereIn('model_id', $modelIds);
        }
    }

    public static function hasMakeFilter(Request $request): bool
    {
        return self::wholeBrandIds($request) !== []
            || $request->integer('brand_id') > 0
            || SearchModelFilter::resolveIds($request) !== [];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{picks: list<array<string, mixed>>, summary: string}
     */
    public static function present(array $filters): array
    {
        $whole = self::idList($filters['brand_ids'] ?? []);
        $modelIds = array_values(array_unique(array_merge(
            self::idList($filters['model_ids'] ?? []),
            self::modelIdsForSeries(self::idList($filters['series_ids'] ?? [])),
        )));
        $legacyBrandId = (int) ($filters['brand_id'] ?? 0);

        if ($whole === [] && $legacyBrandId > 0 && $modelIds === []) {
            $whole = [$legacyBrandId];
        }

        $scopedToLegacyBrand = $whole === [] && $legacyBrandId > 0 && $modelIds !== [];
        $models = $modelIds === []
            ? collect()
            : VehicleModel::query()->whereIn('id', $modelIds)->orderBy('name')->get(['id', 'brand_id', 'name']);

        $brandIds = array_values(array_unique(array_filter(array_merge(
            $whole,
            $scopedToLegacyBrand ? [$legacyBrandId] : [],
            $models->pluck('brand_id')->map(fn ($id) => (int) $id)->all(),
        ))));

        $names = $brandIds === []
            ? collect()
            : VehicleBrand::query()->whereIn('id', $brandIds)->pluck('name', 'id');

        /** @var array<int, array<string, mixed>> $picks */
        $picks = [];

        foreach ($whole as $brandId) {
            $picks[$brandId] = self::blankPick($brandId, (string) ($names[$brandId] ?? ''), true);
        }

        foreach ($models as $model) {
            $brandId = (int) $model->brand_id;

            if ($scopedToLegacyBrand && $brandId !== $legacyBrandId) {
                continue;
            }

            if (! isset($picks[$brandId])) {
                $picks[$brandId] = self::blankPick($brandId, (string) ($names[$brandId] ?? ''), false);
            }

            if ($picks[$brandId]['all']) {
                continue;
            }

            $picks[$brandId]['modelIds'][] = (int) $model->id;
            $picks[$brandId]['modelNames'][(string) $model->id] = $model->name;
        }

        $picks = array_values($picks);

        return [
            'picks' => $picks,
            'summary' => self::summary($picks),
        ];
    }

    /** @return array<string, string> */
    public static function fuelOptions(): array
    {
        return [
            'petrol' => __('messages.fuel_petrol'),
            'diesel' => __('messages.fuel_diesel'),
            'lpg' => __('messages.fuel_lpg'),
            'electric' => __('messages.fuel_electric'),
            'hybrid' => __('messages.fuel_hybrid'),
            'plug-in-hybrid' => __('messages.fuel_plug_in_hybrid'),
        ];
    }

    /** @return array<string, string> */
    public static function transmissionOptions(): array
    {
        return [
            'manual' => __('messages.transmission_manual'),
            'automatic' => __('messages.transmission_automatic'),
        ];
    }

    /** @return list<int> */
    public static function wholeBrandIds(Request $request): array
    {
        return self::idList($request->input('brand_ids', []));
    }

    /**
     * @param  list<array<string, mixed>>  $picks
     */
    public static function summary(array $picks): string
    {
        $parts = [];

        foreach ($picks as $pick) {
            $name = (string) ($pick['name'] ?? '');

            if ($name === '') {
                continue;
            }

            $modelIds = array_map('intval', (array) ($pick['modelIds'] ?? []));
            $modelNames = (array) ($pick['modelNames'] ?? []);

            if (($pick['all'] ?? false) || $modelIds === []) {
                $parts[] = $name;

                continue;
            }

            $labels = [];

            foreach ($modelIds as $modelId) {
                $label = $modelNames[(string) $modelId] ?? $modelNames[$modelId] ?? null;

                if (is_string($label) && $label !== '') {
                    $labels[] = $label;
                }
            }

            $parts[] = $labels === [] ? $name : $name.' '.implode(', ', $labels);
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  list<int>  $seriesIds
     * @return list<int>
     */
    private static function modelIdsForSeries(array $seriesIds): array
    {
        if ($seriesIds === []) {
            return [];
        }

        $expanded = [];

        foreach (VehicleModel::query()->whereIn('id', $seriesIds)->get() as $series) {
            $expanded = array_merge($expanded, $series->descendantIds());
        }

        return VehicleModel::query()
            ->whereIn('id', array_unique($expanded))
            ->where('type', 'model')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return list<int> */
    private static function idList(mixed $values): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', (array) $values),
            fn (int $id) => $id > 0,
        )));
    }

    /** @return array<string, mixed> */
    private static function blankPick(int $brandId, string $name, bool $all): array
    {
        return [
            'id' => $brandId,
            'name' => $name,
            'all' => $all,
            'modelIds' => [],
            'modelNames' => [],
        ];
    }
}
