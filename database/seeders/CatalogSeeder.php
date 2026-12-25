<?php

namespace Database\Seeders;

use App\Models\Region;
use App\Support\VehicleCatalog;
use App\Support\VehicleFeatures;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRegions();
        VehicleFeatures::sync();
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
}
