<?php

namespace App\Services;

use App\Enums\SearchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SearchFilterHelper
{
    private const ARRAY_INT_KEYS = [
        'brand_ids', 'model_ids', 'series_ids', 'features',
    ];

    /** Filters where several values can be picked. The others are one word or number. */
    private const LIST_KEYS = [
        ...self::ARRAY_INT_KEYS,
        'fuel_type', 'transmission', 'drivetrain', 'body_type', 'euro_standard', 'doors', 'seats',
    ];

    private const RANGE_KEYS = [
        'year', 'price', 'mileage', 'engine_power',
    ];

    private const UI_KEYS = [
        'page', 'per_page', 'sort', 'view', 'scope', 'for_parts',
    ];

    private const EXTENDED_KEYS = [
        'mileage_from', 'mileage_to', 'drivetrain',
        'body_type', 'features', 'price_negotiable', 'has_vin', 'has_video',
        'engine_power_from', 'engine_power_to', 'euro_standard', 'doors', 'seats', 'city',
        'location_type', 'country_code',
    ];

    public function hasExtendedFilters(Request $request): bool
    {
        foreach (self::EXTENDED_KEYS as $key) {
            if ($request->filled($key)) {
                return true;
            }
        }

        return false;
    }

    public function hasSearchCriteria(Request $request): bool
    {
        return $this->filtersFromRequest($request) !== [];
    }

    public function shouldOpenExtendedSearch(Request $request): bool
    {
        return ! $this->hasSearchCriteria($request) || $this->hasExtendedFilters($request);
    }

    /** @return array<string, mixed> */
    public function filtersFromRequest(Request $request): array
    {
        $input = $request->isMethod('GET')
            ? $request->query()
            : $request->except(['_token', 'name', 'alert_enabled']);

        $filters = collect($input)
            ->except(self::UI_KEYS)
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
            ->all();

        return $this->normalizeFilters($filters);
    }

    /** @param array<string, mixed> $filters */
    public function normalizeFilters(array $filters): array
    {
        foreach ($filters as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            if (in_array($key, self::LIST_KEYS, true)) {
                $filters[$key] = array_values(array_filter($value, 'is_scalar'));
            } else {
                unset($filters[$key]);
            }
        }

        foreach (self::ARRAY_INT_KEYS as $key) {
            if (! isset($filters[$key])) {
                continue;
            }

            $filters[$key] = SearchModelFilter::idList($filters[$key]);
        }

        foreach (self::RANGE_KEYS as $key) {
            $from = $filters[$key.'_from'] ?? null;
            $to = $filters[$key.'_to'] ?? null;

            if (is_numeric($from) && is_numeric($to) && $from > $to) {
                $filters[$key.'_from'] = $to;
                $filters[$key.'_to'] = $from;
            }
        }

        if (isset($filters['brand_id'])) {
            $filters['brand_id'] = (int) $filters['brand_id'];
        }

        if (isset($filters['region_id'])) {
            $filters['region_id'] = (int) $filters['region_id'];
        }

        return $filters;
    }

    /**
     * The lower and the upper limit, also when the visitor typed them the wrong way round.
     *
     * @return array{0: ?int, 1: ?int}
     */
    public static function range(Request $request, string $key): array
    {
        $from = $request->filled($key.'_from') ? $request->integer($key.'_from') : null;
        $to = $request->filled($key.'_to') ? $request->integer($key.'_to') : null;

        return $from !== null && $to !== null && $from > $to ? [$to, $from] : [$from, $to];
    }

    public static function applyRange(Builder $query, Request $request, string $key, string $column): void
    {
        [$from, $to] = self::range($request, $key);

        if ($from !== null) {
            $query->where($column, '>=', $from);
        }

        if ($to !== null) {
            $query->where($column, '<=', $to);
        }
    }

    public function formUrlFromRequest(Request $request, SearchScope $scope): string
    {
        $params = collect($request->query())
            ->except(self::UI_KEYS)
            ->put('scope', $scope->value)
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
            ->all();

        if ($params === []) {
            return route('search.form', ['scope' => $scope->value]);
        }

        return route('search.form').'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function resultsUrlFromRequest(Request $request, SearchScope $scope): string
    {
        $params = collect($request->query())
            ->except(['page'])
            ->filter(fn ($value) => $value !== null && $value !== '' && $value !== [])
            ->all();

        $route = route($scope->resultsRouteName());

        if ($params === []) {
            return $route;
        }

        return $route.'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, mixed> $filters */
    public function searchUrlFromFilters(array $filters, ?SearchScope $scope = null): string
    {
        $filters = $this->normalizeFilters($filters);
        // A saved import search still opens the imports, also while that tab is hidden.
        $scope ??= SearchScope::tryFrom((string) ($filters['scope'] ?? '')) ?? SearchScope::Listings;
        unset($filters['scope']);

        if ($filters === []) {
            return route($scope->resultsRouteName());
        }

        return route($scope->resultsRouteName()).'?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, mixed> $filters */
    public function filtersHash(array $filters): string
    {
        $normalized = $this->normalizeFilters($filters);

        ksort($normalized);

        foreach ($normalized as $key => $value) {
            if (is_array($value)) {
                $normalized[$key] = array_values(array_unique(array_map('strval', $value)));
                sort($normalized[$key]);
            }
        }

        return hash('sha256', json_encode($normalized));
    }
}
