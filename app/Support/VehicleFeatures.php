<?php

namespace App\Support;

use App\Models\VehicleFeature;
use App\Models\VehicleFeatureCategory;

/**
 * The one list of car features, kept in database/data/vehicle_features.json.
 * A slug never changes, even when it no longer fits the name, because ads and dealers' systems point at it.
 */
final class VehicleFeatures
{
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
