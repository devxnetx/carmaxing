<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /**
     * What every new ad needs besides its brand, model, year, price and place.
     *
     * @return array<string, mixed>
     */
    protected function requiredAdFacts(): array
    {
        Storage::fake('public');
        Storage::fake('originals');

        return [
            'mileage' => 120000,
            'fuel_type' => 'diesel',
            'transmission' => 'manual',
            'images' => [UploadedFile::fake()->image('car.jpg', 40, 30)],
        ];
    }
}
