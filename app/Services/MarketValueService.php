<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Support\Facades\Cache;

class MarketValueService
{
    private const DEAL_CACHE_SECONDS = 3600;

    private const MIN_DEAL = 100;

    /** A bigger gap usually means a damaged car or a typing mistake, not a deal. */
    private const MAX_DEAL_SHARE = 0.4;

    /** @var array<string, int> */
    private array $deals = [];

    /** How many euro the asking price is below similar cars, or null when it is not a clear deal. */
    public function deal(Listing $listing): ?int
    {
        if (! $this->canBeDeal($listing)) {
            return null;
        }

        $key = $this->dealKey($listing);
        $this->deals[$key] ??= (int) Cache::remember($key, self::DEAL_CACHE_SECONDS, fn () => $this->calculateDeal($listing));

        return $this->deals[$key] ?: null;
    }

    /**
     * Read the saved deals of a whole page of cards at once.
     *
     * @param  iterable<int, Listing>  $listings
     */
    public function preloadDeals(iterable $listings): void
    {
        $keys = [];

        foreach ($listings as $listing) {
            if ($this->canBeDeal($listing)) {
                $keys[] = $this->dealKey($listing);
            }
        }

        if ($keys === []) {
            return;
        }

        foreach (Cache::many($keys) as $key => $deal) {
            if ($deal !== null) {
                $this->deals[$key] = (int) $deal;
            }
        }
    }

    private function canBeDeal(Listing $listing): bool
    {
        return ! $listing->isAuction()
            && ! $listing->for_parts
            && $listing->hasFixedPrice()
            && $listing->price > 0
            && $listing->year
            && $listing->currency === 'EUR';
    }

    private function dealKey(Listing $listing): string
    {
        return "listing-deal:{$listing->id}:{$listing->price}";
    }

    private function calculateDeal(Listing $listing): int
    {
        $estimate = $this->estimate($listing);

        if (! $estimate
            || $estimate['delta'] < self::MIN_DEAL
            || $estimate['delta'] > $estimate['average'] * self::MAX_DEAL_SHARE) {
            return 0;
        }

        return $estimate['delta'];
    }

    /** @return array{average: ?int, delta: ?int, sample_size: int}|null */
    public function estimate(Listing $listing): ?array
    {
        if ($listing->for_parts || $listing->price_on_request || ! $listing->price) {
            return null;
        }

        $similar = $this->similar($listing, $listing->id);

        if (! $similar) {
            return null;
        }

        return [
            'average' => $similar['average'],
            'delta' => $similar['average'] - $listing->price,
            'sample_size' => $similar['sample_size'],
        ];
    }

    /**
     * What similar cars cost on average. The car itself needs no price yet, so the ad form can ask too.
     *
     * @return array{average: int, sample_size: int}|null
     */
    public function similar(Listing $listing, ?int $exceptId = null): ?array
    {
        // An auction shows its last bid or its start price, which says little about what the car is worth.
        $query = Listing::query()
            ->inMarket()
            ->withPrice()
            ->where('currency', 'EUR')
            ->where(fn ($type) => $type->whereNull('pricing_type')->orWhere('pricing_type', '!=', 'auction'))
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where('brand_id', $listing->brand_id)
            ->whereBetween('year', [max(1990, $listing->year - 2), $listing->year + 2]);

        if ($listing->model_id) {
            $query->where('model_id', $listing->model_id);

            // Two ads under "Other" are only alike when the typed names match.
            if ($listing->model?->is_other) {
                $query->where('custom_brand', $listing->custom_brand)
                    ->where('custom_model', $listing->custom_model);
            }
        }

        if ($listing->mileage) {
            $margin = max(30000, (int) ($listing->mileage * 0.35));
            $query->whereBetween('mileage', [
                max(0, $listing->mileage - $margin),
                $listing->mileage + $margin,
            ]);
        }

        $prices = $query->pluck('price');
        $sampleSize = $prices->count();

        if ($sampleSize < 3) {
            return null;
        }

        return [
            'average' => (int) round($prices->avg()),
            'sample_size' => $sampleSize,
        ];
    }
}
