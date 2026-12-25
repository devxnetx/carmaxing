<?php

namespace App\Services;

use Illuminate\Http\Request;

/** What to offer when a search finds nothing: the same search with one filter less. */
class WiderSearch
{
    /** The filters each step drops, and what it puts in their place. */
    private const STEPS = [
        'place' => [['region_id', 'city', 'map_lat', 'map_lng', 'radius_km'], ['location_type' => 'bg']],
        'country' => [['country_code'], ['location_type' => 'abroad']],
        'fuel' => [['fuel_type'], []],
        'price' => [['price_from', 'price_to', 'include_unpriced'], []],
    ];

    public function __construct(private ListingSearchService $search) {}

    /**
     * Only searches that find cars, at most three.
     *
     * @return list<array{key: string, label: string, count: int, filters: array<string, mixed>}>
     */
    public function suggestions(Request $request): array
    {
        $abroad = $request->input('location_type') === 'abroad';
        $filters = $request->except(['page']);
        $found = [];

        foreach (self::STEPS as $key => [$dropped, $added]) {
            if (($key === 'place' && $abroad) || ($key === 'country' && ! $abroad)
                || ! collect($dropped)->contains(fn (string $name) => $request->filled($name))) {
                continue;
            }

            $wider = [...array_diff_key($filters, array_flip($dropped)), ...$added];
            $count = $this->search->count(Request::create('/search', 'GET', $wider));

            if ($count > 0) {
                $found[] = ['key' => $key, 'label' => __('messages.wider_'.$key), 'count' => $count, 'filters' => $wider];
            }
        }

        return array_slice($found, 0, 3);
    }
}
