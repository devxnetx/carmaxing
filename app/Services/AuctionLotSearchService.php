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
        $query = AuctionLot::query()
            ->open()
            ->with(['brand', 'model.parent']);

        $this->applyFilters($query, $request);

        $sort = $request->input('sort', 'newest');

        match ($sort) {
            'ending_soon' => $query->orderByRaw('auction_ends_at IS NULL')
                ->orderBy('auction_ends_at')
                ->orderByDesc('id'),
            'price_asc' => $query->orderBy('estimated_min_usd'),
            'price_desc' => $query->orderByDesc('estimated_min_usd'),
            'year_desc' => $query->orderByDesc('year'),
            'mileage_asc' => $query->orderBy('odometer_km'),
            default => $query->orderByDesc('last_seen_at')->orderByDesc('id'),
        };

        return $query->paginate(24)->withQueryString();
    }

    public function count(Request $request): int
    {
        $query = AuctionLot::query()->open();
        $this->applyFilters($query, $request);

        return $query->count();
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

        if ($request->filled('year_from')) {
            $query->where('year', '>=', $request->integer('year_from'));
        }

        if ($request->filled('year_to')) {
            $query->where('year', '<=', $request->integer('year_to'));
        }

        if ($request->filled('price_from')) {
            $query->where('estimated_min_usd', '>=', $request->integer('price_from'));
        }

        if ($request->filled('price_to')) {
            $query->where('estimated_min_usd', '<=', $request->integer('price_to'));
        }

        if ($request->filled('q')) {
            $term = '%'.$request->input('q').'%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('vin', 'like', $term)
                    ->orWhere('external_lot', 'like', $term);
            });
        }
    }
}
