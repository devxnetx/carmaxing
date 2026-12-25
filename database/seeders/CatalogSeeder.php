<?php

namespace Database\Seeders;

use App\Models\Region;
use App\Models\VehicleFeature;
use App\Models\VehicleFeatureCategory;
use App\Support\VehicleCatalog;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRegions();
        $this->seedFeatures();
        VehicleCatalog::sync();
    }

    private function seedRegions(): void
    {
        $regions = json_decode(file_get_contents(database_path('data/regions.json')), true);

        foreach ($regions as $index => $region) {
            Region::query()->create([
                ...$region,
                'sort_order' => $index + 1,
            ]);
        }
    }

    private function seedFeatures(): void
    {
        $data = json_decode(file_get_contents(database_path('data/vehicle_features.json')), true);

        foreach ($data['categories'] as $index => $category) {
            $cat = VehicleFeatureCategory::query()->create([
                ...$category,
                'sort_order' => $index + 1,
            ]);

            foreach ($data['features'][$category['slug']] ?? [] as $fIndex => $feature) {
                VehicleFeature::query()->create([
                    'category_id' => $cat->id,
                    ...$feature,
                    'sort_order' => $fIndex + 1,
                ]);
            }
        }
    }
}
