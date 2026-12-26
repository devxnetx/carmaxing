<?php

namespace App\Services;

use App\Models\AuctionLot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class AuctionLotSearchService
{
    public function search(Request $request): LengthAwarePaginator
    {
        $query = $this->matching($request)
            ->with(['brand', 'model.parent']);

        $sort = $request->input('sort', 'newest');

        match ($sort) {
            'ending_soon' => $query->orderByRaw('auction_ends_at IS NULL')
                ->orderBy('auction_ends_at')
                ->orderByDesc('id'),
            'price_asc' => $query->orderByRaw('estimated_min_usd IS NULL')->orderBy('estimated_min_usd')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('estimated_min_usd')->orderByDesc('id'),
            'year_desc' => $query->orderByDesc('year')->orderByDesc('id'),
            'mileage_asc' => $query->orderByRaw('odometer_km IS NULL')->orderBy('odometer_km')->orderByDesc('id'),
            default => $query->orderByDesc('last_seen_at')->orderByDesc('id'),
        };

        return $query->paginate(24)->withQueryString();
    }

    public function count(Request $request): int
    {
        return $this->matching($request)->count();
    }

    /** Every car on the results page of this search, in no order. */
    public function matching(Request $request): Builder
    {
        $query = AuctionLot::query()->open();
        $this->applyFilters($query, $request);

        return $query;
    }

    /**
     * Open cars like this one: the same model first, then the same brand.
     *
     * @return Collection<int, AuctionLot>
     */
    public function similar(AuctionLot $lot, int $limit = 4): Collection
    {
        if (! $lot->brand_id) {
            return new Collection;
        }

        return AuctionLot::query()
            ->open()
            ->with(['brand', 'model.parent'])
            ->where('brand_id', $lot->brand_id)
            ->whereKeyNot($lot->id)
            ->orderByRaw('CASE WHEN model_id = ? THEN 0 ELSE 1 END', [(int) $lot->model_id])
            ->orderByRaw('auction_ends_at IS NULL')
            ->orderBy('auction_ends_at')
            ->limit($limit)
            ->get();
    }

    public function applyFilters(Builder $query, Request $request): void
    {
        SearchMakeFilter::apply($query, $request);

        SearchFilterHelper::applyRange($query, $request, 'year', 'year');
        SearchFilterHelper::applyRange($query, $request, 'price', 'estimated_min_usd');

        if (is_string($words = $request->input('q')) && $words !== '') {
            $term = '%'.$words.'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('vin', 'like', $term)
                    ->orWhere('external_lot', 'like', $term);
            });
        }
    }
}
