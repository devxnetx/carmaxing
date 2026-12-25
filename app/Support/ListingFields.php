<?php

namespace App\Support;

use App\Models\VehicleModel;
use Closure;
use Illuminate\Validation\Rule;

class ListingFields
{
    /** @var array<string, string> */
    public const FUELS = [
        'petrol' => 'fuel_petrol',
        'diesel' => 'fuel_diesel',
        'lpg' => 'fuel_lpg',
        'cng' => 'fuel_cng',
        'electric' => 'fuel_electric',
        'hybrid' => 'fuel_hybrid',
        'plug-in-hybrid' => 'fuel_plug_in_hybrid',
    ];

    /** @var array<string, string> */
    public const TRANSMISSIONS = [
        'manual' => 'transmission_manual',
        'automatic' => 'transmission_automatic',
        'semi-automatic' => 'transmission_semi',
    ];

    /** @var array<string, string> */
    public const DRIVETRAINS = [
        'fwd' => 'drivetrain_fwd',
        'rwd' => 'drivetrain_rwd',
        'awd' => 'drivetrain_awd',
        '4x4' => 'drivetrain_4x4',
    ];

    /** @var array<string, string> */
    public const BODIES = [
        'sedan' => 'body_sedan',
        'hatchback' => 'body_hatchback',
        'wagon' => 'body_wagon',
        'suv' => 'body_suv',
        'coupe' => 'body_coupe',
        'cabrio' => 'body_cabrio',
        'van' => 'body_van',
        'pickup' => 'body_pickup',
    ];

    /** @var list<string> */
    public const EUROS = ['euro1', 'euro2', 'euro3', 'euro4', 'euro5', 'euro6', 'euro6d'];

    /** @var array<string, string> */
    public const REGISTRATIONS = [
        'permanent' => 'registration_permanent',
        'temporary' => 'registration_temporary',
    ];

    /** @param  array<string, string>  $labeled */
    public static function labels(array $labeled): array
    {
        $labels = [];

        foreach ($labeled as $value => $key) {
            $labels[$value] = __('messages.'.$key);
        }

        return $labels;
    }

    /** @param  array<string, string>|list<string>  $allowed */
    public static function rule(array $allowed): array
    {
        $values = array_is_list($allowed) ? $allowed : array_keys($allowed);

        return ['nullable', 'string', Rule::in($values)];
    }

    public static function modelMatchesBrand(int $modelId, int $brandId): bool
    {
        $model = VehicleModel::query()->with('parent')->find($modelId);

        if (! $model) {
            return false;
        }

        if ((int) $model->brand_id === $brandId) {
            return true;
        }

        return $model->parent !== null && (int) $model->parent->brand_id === $brandId;
    }

    public static function modelRule(int $brandId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($brandId) {
            if ($brandId < 1 || ! is_numeric($value)) {
                return;
            }

            if (! self::modelMatchesBrand((int) $value, $brandId)) {
                $fail(__('messages.model_brand_mismatch'));
            }
        };
    }

    /** @param  array<string, string>|list<string>  $allowed
     * @return list<string>
     */
    public static function onlyAllowed(mixed $value, array $allowed): array
    {
        $values = array_is_list($allowed) ? $allowed : array_keys($allowed);
        $items = is_array($value) ? $value : (is_string($value) && $value !== '' ? [$value] : []);

        return array_values(array_intersect($values, array_filter($items, 'is_string')));
    }
}
