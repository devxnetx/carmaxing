<?php

namespace App\Services;

use App\Enums\TenderStatus;
use App\Models\Tender;
use App\Support\ListingFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TenderSearchService
{
    public function search(Request $request): LengthAwarePaginator
    {
        $query = $this->matching($request)
            ->with(['brand', 'model.parent', 'region', 'images']);

        $sort = $request->input('sort', 'ending_soon');

        match ($sort) {
            'price_asc' => $query->orderByRaw('COALESCE(current_high_bid_amount, starting_price)'),
            'price_desc' => $query->orderByRaw('COALESCE(current_high_bid_amount, starting_price) DESC'),
            'year_desc' => $query->orderByDesc('year'),
            'newest' => $query->orderByDesc('starts_at'),
            default => $query->orderBy('ends_at'),
        };

        return $query->paginate(24)->withQueryString();
    }

    /** Every auction on the results page of this search, in no order. */
    public function matching(Request $request): Builder
    {
        $query = Tender::query()->fromActiveSeller();
        $this->applyPeriodScope($query, $request);
        $this->applyFilters($query, $request);

        return $query;
    }

    public function applyPeriodScope(Builder $query, Request $request): void
    {
        match ($request->input('tender_period')) {
            'upcoming' => $query
                ->where('status', TenderStatus::Active)
                ->where('starts_at', '>', now()),
            'today' => $query
                ->where('status', TenderStatus::Active)
                ->where('starts_at', '<=', now())
                ->whereBetween('ends_at', [
                    now('Europe/Sofia')->startOfDay()->utc(),
                    now('Europe/Sofia')->endOfDay()->utc(),
                ]),
            'past' => $query->where('status', '!=', TenderStatus::Cancelled)->where(function (Builder $builder) {
                $builder
                    ->where('ends_at', '<=', now())
                    ->orWhereIn('status', [TenderStatus::Ended, TenderStatus::Awarded]);
            }),
            default => $query->active(),
        };
    }

    public function applyFilters(Builder $query, Request $request): void
    {
        SearchMakeFilter::apply($query, $request);

        SearchFilterHelper::applyRange($query, $request, 'year', 'year');
        SearchFilterHelper::applyRange($query, $request, 'mileage', 'mileage');
        SearchFilterHelper::applyRange($query, $request, 'engine_power', 'engine_power_hp');
        $this->applyPriceRange($query, $request);

        foreach ([
            'fuel_type' => ListingFields::FUELS,
            'transmission' => ListingFields::TRANSMISSIONS,
            'body_type' => ListingFields::BODIES,
        ] as $column => $allowed) {
            $picked = ListingFields::onlyAllowed($request->input($column), $allowed);

            if ($picked !== []) {
                $query->whereIn($column, $picked);
            }
        }

        if ($request->filled('region_id')) {
            $query->where('region_id', $request->integer('region_id'));
        }

        if (is_string($city = $request->input('city')) && trim($city) !== '') {
            $query->where('city', trim($city));
        }

        $this->applyWords($query, $request->input('q'));
    }

    /** The price of an auction is its highest bid, and before the first bid the starting price. */
    private function applyPriceRange(Builder $query, Request $request): void
    {
        [$from, $to] = SearchFilterHelper::range($request, 'price');

        if ($from !== null) {
            $query->whereRaw('COALESCE(current_high_bid_amount, starting_price) >= ?', [$from]);
        }

        if ($to !== null) {
            $query->whereRaw('COALESCE(current_high_bid_amount, starting_price) <= ?', [$to]);
        }
    }

    private function applyWords(Builder $query, mixed $text): void
    {
        $words = is_string($text) ? preg_split('/\s+/u', trim($text), 6, PREG_SPLIT_NO_EMPTY) : [];

        foreach ($words ?: [] as $word) {
            $term = '%'.$word.'%';
            $query->where(function (Builder $match) use ($term) {
                foreach (['custom_brand', 'custom_model', 'car_variant', 'description', 'reference_number'] as $column) {
                    $match->orWhere($column, 'like', $term);
                }

                $match->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', $term))
                    ->orWhereHas('model', fn (Builder $model) => $model->where('name', 'like', $term)
                        ->orWhereHas('parent', fn (Builder $parent) => $parent->where('name', 'like', $term)));
            });
        }
    }
}
