<?php

namespace App\Services;

use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use App\Support\VehicleCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Reads what a VIN says about a car, from the free vPIC service of the US road safety agency.
 * It knows cars made for the US. For other cars only the brand is used, because the rest is often wrong.
 */
class VinDecoder
{
    private const URL = 'https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValues/';

    private const KEPT = [
        'Make', 'Model', 'ModelYear', 'Trim', 'Series', 'BodyClass', 'DriveType', 'EngineHP', 'DisplacementCC',
        'FuelTypePrimary', 'ElectrificationLevel', 'TransmissionStyle', 'ErrorCode',
    ];

    /** A corrected, incomplete or unknown VIN, or one whose year doesn't fit. */
    private const DOUBTFUL_ERRORS = ['1', '2', '3', '4', '5', '6', '7', '11', '400'];

    /**
     * @return array{status: 'filled'|'brand'|'unknown'|'invalid'|'unavailable', name: ?string, fields: array<string, string>}
     */
    public function decode(string $vin): array
    {
        $vin = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $vin));

        // I, O and Q are never used, so they can't be mistaken for 1 and 0.
        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return $this->answer('invalid');
        }

        $data = $this->lookup($vin);

        if ($data === null) {
            return $this->answer('unavailable');
        }

        $brand = filled($data['Make'] ?? null) ? VehicleCatalog::findBrand((string) $data['Make']) : null;

        if (! $brand || $brand->is_other) {
            return $this->answer('unknown');
        }

        if (! $this->isForTheUs($vin, $data)) {
            return $this->answer('brand', $brand->name, ['brand_id' => (string) $brand->id]);
        }

        $model = $this->model($brand, $data);
        $trim = trim((string) ($data['Trim'] ?? ''));
        // "xDrive35i" is already the model in our list.
        $trimIsModel = $model && VehicleCatalog::key($trim) === VehicleCatalog::key((string) $model->getRawOriginal('name'));

        return $this->answer(
            'filled',
            implode(' ', array_filter([$data['ModelYear'], $brand->name, $data['Model'] ?? null, $trim])),
            array_filter([
                'brand_id' => (string) $brand->id,
                'model_id' => $model ? (string) $model->id : null,
                'year' => (string) $data['ModelYear'],
                'fuel_type' => $this->fuel($data),
                'body_type' => $this->body((string) ($data['BodyClass'] ?? '')),
                'transmission' => $this->transmission((string) ($data['TransmissionStyle'] ?? '')),
                'drivetrain' => $this->drivetrain((string) ($data['DriveType'] ?? '')),
                'engine_power_hp' => $this->number($data['EngineHP'] ?? null),
                'engine_displacement_cc' => $this->number($data['DisplacementCC'] ?? null),
                'car_variant' => $trimIsModel ? null : mb_substr($trim, 0, 120),
            ], filled(...)),
        );
    }

    /** @return array<string, string>|null null when the service didn't answer */
    private function lookup(string $vin): ?array
    {
        $saved = DB::table('vin_lookups')->where('vin', $vin)->value('data');

        if ($saved !== null) {
            return json_decode($saved, true);
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->get(self::URL.$vin, ['format' => 'json']);
            $result = $response->successful() ? $response->json('Results.0') : null;
        } catch (\Throwable $e) {
            report($e);
            $result = null;
        }

        if (! is_array($result)) {
            return null;
        }

        $data = array_filter(array_intersect_key($result, array_flip(self::KEPT)), fn ($value) => is_scalar($value) && $value !== '');

        DB::table('vin_lookups')->insertOrIgnore([
            'vin' => $vin,
            'data' => json_encode($data),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $data;
    }

    /** @param  array<string, string>  $data */
    private function isForTheUs(string $vin, array $data): bool
    {
        $errors = preg_split('/[^0-9]+/', (string) ($data['ErrorCode'] ?? '0'), -1, PREG_SPLIT_NO_EMPTY);
        $year = (int) ($data['ModelYear'] ?? 0);

        return $this->checkDigitFits($vin)
            && array_intersect($errors, self::DOUBTFUL_ERRORS) === []
            && $year >= 1981
            && $year <= (int) date('Y') + 1;
    }

    /** The ninth character is a checksum in North America. Most European makers put any letter there. */
    private function checkDigitFits(string $vin): bool
    {
        $values = array_combine(str_split('ABCDEFGHJKLMNPRSTUVWXYZ'), [1, 2, 3, 4, 5, 6, 7, 8, 1, 2, 3, 4, 5, 7, 9, 2, 3, 4, 5, 6, 7, 8, 9]);
        $weights = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;

        foreach (str_split($vin) as $position => $character) {
            $sum += $weights[$position] * (ctype_digit($character) ? (int) $character : $values[$character]);
        }

        $rest = $sum % 11;

        return $vin[8] === ($rest === 10 ? 'X' : (string) $rest);
    }

    /** @param  array<string, string>  $data */
    private function model(VehicleBrand $brand, array $data): ?VehicleModel
    {
        $name = trim((string) ($data['Model'] ?? ''));

        if ($name === '') {
            return null;
        }

        $model = VehicleCatalog::findModel($brand, $name)
            // "328i" is "328" in our list.
            ?? (preg_match('/^(M?\d{3})[a-z]+$/i', $name, $match) ? VehicleCatalog::findModel($brand, $match[1]) : null);

        if (! $model || $model->is_other) {
            return null;
        }

        if (! VehicleModel::query()->where('parent_id', $model->id)->exists()) {
            return $model;
        }

        // A series can't be picked by itself, only what is under it. The version is in the trim, as "xDrive35i" or "328i xDrive".
        foreach ([(string) ($data['Trim'] ?? ''), strtok((string) ($data['Trim'] ?? ''), ' ') ?: ''] as $trim) {
            foreach ([$trim, (string) preg_replace('/^(M?\d{3})[a-z]+$/i', '$1', $trim)] as $candidate) {
                $child = $candidate !== '' ? VehicleCatalog::findModel($brand, $candidate, $model) : null;

                if ($child) {
                    return $child;
                }
            }
        }

        return null;
    }

    /** @param  array<string, string>  $data */
    private function fuel(array $data): ?string
    {
        $electric = strtoupper((string) ($data['ElectrificationLevel'] ?? ''));
        $fuel = strtolower((string) ($data['FuelTypePrimary'] ?? ''));

        return match (true) {
            str_contains($electric, 'PHEV') => 'plug-in-hybrid',
            str_contains($electric, 'BEV') => 'electric',
            // A mild hybrid is sold as a petrol or diesel car.
            str_contains($electric, 'HEV') && ! str_contains($electric, 'MILD') => 'hybrid',
            str_contains($fuel, 'diesel') => 'diesel',
            str_contains($fuel, 'gasoline'), str_contains($fuel, 'flexible') => 'petrol',
            str_contains($fuel, 'electric') => 'electric',
            str_contains($fuel, 'natural gas') => 'cng',
            str_contains($fuel, 'petroleum gas') => 'lpg',
            default => null,
        };
    }

    private function body(string $body): ?string
    {
        $body = strtolower($body);

        return match (true) {
            str_contains($body, 'sedan') => 'sedan',
            str_contains($body, 'hatchback') => 'hatchback',
            str_contains($body, 'wagon') => 'wagon',
            str_contains($body, 'convertible'), str_contains($body, 'roadster') => 'cabrio',
            str_contains($body, 'coupe') => 'coupe',
            str_contains($body, 'sport utility'), str_contains($body, 'crossover') => 'suv',
            str_contains($body, 'pickup') => 'pickup',
            str_contains($body, 'van') => 'van',
            default => null,
        };
    }

    private function transmission(string $gearbox): ?string
    {
        $gearbox = strtolower($gearbox);

        return match (true) {
            str_contains($gearbox, 'automated manual') => 'semi-automatic',
            str_contains($gearbox, 'automatic'), str_contains($gearbox, 'cvt'), str_contains($gearbox, 'dual-clutch') => 'automatic',
            str_contains($gearbox, 'manual') => 'manual',
            default => null,
        };
    }

    private function drivetrain(string $drive): ?string
    {
        return match (true) {
            str_starts_with($drive, 'AWD') => 'awd',
            str_starts_with($drive, '4WD') => '4x4',
            str_starts_with($drive, 'FWD') => 'fwd',
            str_starts_with($drive, 'RWD') => 'rwd',
            default => null,
        };
    }

    private function number(mixed $value): ?string
    {
        return is_numeric($value) && $value >= 1 && $value <= 65535 ? (string) round((float) $value) : null;
    }

    /** @param  array<string, string>  $fields */
    private function answer(string $status, ?string $name = null, array $fields = []): array
    {
        return ['status' => $status, 'name' => $name, 'fields' => $fields];
    }
}
