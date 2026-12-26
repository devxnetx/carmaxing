<?php

namespace App\Support;

use App\Models\VehicleFeature;
use App\Models\VehicleFeatureCategory;
use Illuminate\Support\Collection;

/**
 * The one list of car features, kept in database/data/vehicle_features.json.
 * A slug never changes, even when it no longer fits the name, because ads and dealers' systems point at it.
 */
final class VehicleFeatures
{
    /** Shown first in the ad form, because buyers look for these most. A judgement, not a measurement. */
    public const POPULAR = [
        'multi-zone-climate', 'navigation', 'leather-interior', 'heated-seats', 'rear-camera', 'parking-sensors',
        'cruise-control', 'led-lights', 'panorama', 'alloy-wheels', 'tow-hook', 'service-book',
    ];

    /**
     * @param  Collection<int, VehicleFeatureCategory>  $categories
     * @return Collection<int, VehicleFeature>
     */
    public static function popular(Collection $categories): Collection
    {
        $bySlug = $categories->flatMap->features->keyBy('slug');

        return collect(self::POPULAR)->map(fn (string $slug) => $bySlug->get($slug))->filter()->values();
    }

    /** Puts the names, groups and order from the file into the database. Ads keep the features they have. */
    public static function sync(): void
    {
        $data = json_decode(
            (string) file_get_contents(database_path('data/vehicle_features.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($data['categories'] as $index => $category) {
            $group = VehicleFeatureCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [...$category, 'sort_order' => $index + 1],
            );

            foreach ($data['features'][$category['slug']] as $position => $feature) {
                VehicleFeature::query()->updateOrCreate(
                    ['slug' => $feature['slug']],
                    [...$feature, 'category_id' => $group->id, 'sort_order' => $position + 1],
                );
            }
        }

        CatalogCache::clear();
    }
}
