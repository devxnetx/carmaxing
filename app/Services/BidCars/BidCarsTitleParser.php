<?php

namespace App\Services\BidCars;

use App\Support\VehicleCatalog;

class BidCarsTitleParser
{
    /**
     * @return array{year: ?int, make: ?string, model: ?string, variant: ?string}
     */
    public function parse(string $title): array
    {
        $title = trim($title);

        if ($title === '') {
            return [
                'year' => null,
                'make' => null,
                'model' => null,
                'variant' => null,
            ];
        }

        if (! preg_match('/^((?:19|20)\d{2})\s+(.+)$/', $title, $matches)) {
            return [
                'year' => null,
                'make' => null,
                'model' => null,
                'variant' => null,
            ];
        }

        $year = (int) $matches[1];
        $remainder = trim($matches[2]);

        $main = $remainder;
        $variant = null;

        if (str_contains($remainder, ',')) {
            [$main, $variant] = array_map(trim(...), explode(',', $remainder, 2));
        }

        [$make, $model] = VehicleCatalog::splitBrand($main);

        return [
            'year' => $year,
            'make' => $make !== '' ? $make : null,
            'model' => $model,
            'variant' => $variant ?: null,
        ];
    }
}
