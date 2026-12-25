<?php

namespace App\Support;

use App\Models\VehicleBrand;
use App\Models\VehicleModel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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

    /**
     * A seller who picks "Other" has to type the name.
     *
     * @return array<string, list<mixed>>
     */
    public static function customNameRules(Request $request): array
    {
        $name = ['nullable', 'string', 'max:60', 'regex:/^[\pL\pN#][\pL\pN\s\-.,\/&+\'!()#]*$/u'];

        return [
            'custom_brand' => [Rule::requiredIf(self::isOther(VehicleBrand::class, $request->input('brand_id'))), ...$name],
            'custom_model' => [Rule::requiredIf(self::isOther(VehicleModel::class, $request->input('model_id'))), ...$name],
        ];
    }

    /** @return array<string, string> */
    public static function customNameMessages(): array
    {
        return [
            'custom_brand.required' => __('messages.form_required.custom_brand'),
            'custom_model.required' => __('messages.form_required.custom_model'),
            'custom_brand.regex' => __('messages.custom_name_invalid'),
            'custom_model.regex' => __('messages.custom_name_invalid'),
        ];
    }

    /**
     * What to do about an empty field. The website form shows the same text before sending.
     *
     * @return array<string, string>
     */
    public static function requiredMessages(): array
    {
        $messages = [];

        foreach ((array) __('messages.form_required') as $field => $text) {
            $messages[$field.'.required'] = $text;
        }

        return $messages;
    }

    /**
     * Keeps a typed name only next to "Other", so it can't outlive a later change.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function keepCustomNames(array $data): array
    {
        foreach (['brand' => VehicleBrand::class, 'model' => VehicleModel::class] as $part => $class) {
            $typed = $data["custom_{$part}"] ?? null;
            unset($data["custom_{$part}"]);

            if (array_key_exists("{$part}_id", $data)) {
                $data["custom_{$part}"] = is_string($typed) && self::isOther($class, $data["{$part}_id"])
                    ? Str::squish($typed)
                    : null;
            }
        }

        return $data;
    }

    /** @param  class-string<VehicleBrand|VehicleModel>  $class */
    private static function isOther(string $class, mixed $id): bool
    {
        return is_numeric($id) && $class::query()->whereKey((int) $id)->where('is_other', true)->exists();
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
