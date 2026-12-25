<?php

namespace App\Services\MobileBg;

use App\Models\Region;
use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Support\VehicleCatalog;

class MobileBgCatalogMapper
{
    public function resolveBrand(string $name): VehicleBrand
    {
        return VehicleCatalog::findBrand($name)
            ?? VehicleCatalog::addBrand(VehicleCatalog::canonicalBrand($name));
    }

    public function resolveModel(VehicleBrand $brand, string $modelName): VehicleModel
    {
        $modelName = trim($modelName);

        if ($modelName === '') {
            return VehicleCatalog::otherModel($brand);
        }

        return VehicleCatalog::findModel($brand, $modelName)
            ?? VehicleCatalog::addModel($brand, $modelName);
    }

    public function resolveRegion(?string $regionName): ?int
    {
        if (! $regionName) {
            return null;
        }

        $needle = mb_strtolower(trim($regionName));

        $region = Region::query()
            ->get()
            ->first(function (Region $region) use ($needle) {
                return str_contains(mb_strtolower($region->name_bg), $needle)
                    || str_contains($needle, mb_strtolower($region->name_bg));
            });

        return $region?->id;
    }
}
