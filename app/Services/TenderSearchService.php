<?php

namespace App\Services;

use App\Enums\TenderStatus;
use App\Models\Tender;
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
            'price_asc' => $query->orderBy('starting_price'),
            'price_desc' => $query->orderByDesc('starting_price'),
            'year_desc' => $query->orderByDesc('year'),
            'newest' => $query->orderByDesc('starts_at'),
            default => $query->orderBy('ends_at'),
        };

        return $query->paginate(24)->withQueryString();
    }

    /** Every auction on the results page of this search, in no order. */
    public function matching(Request $request): Builder
    {
        $query = Tender::query();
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
            'past' => $query->where(function (Builder $builder) {
                $builder
                    ->where('ends_at', '<=', now())
                    ->orWhereIn('status', [TenderStatus::Ended, TenderStatus::Awarded]);
            }),
            default => $query->active(),
        };
    }

    public function applyFilters(Builder $query, Request $request): void
    {
        if ($request->filled('region_id')) {
            $query->where('region_id', $request->integer('region_id'));
        }
    }
}
