<?php

namespace App\Support;

/**
 * The parts a seller can offer from a car for parts. The names are in lang/{locale}/parts.php.
 * The icons are Material Design Icons, which the phone app has under the same names.
 *
 * Airbags are left out on purpose until a lawyer confirms that used ones may be offered.
 */
class CarParts
{
    public const HIGHEST_PRICE = 100000;

    /** @var array<string, array<string, string>> group => part => icon */
    public const GROUPS = [
        'engine' => [
            'engine' => 'engine',
            'turbo' => 'car-turbocharger',
            'injectors' => 'needle',
            'fuel_pump' => 'fuel',
            'alternator' => 'car-battery',
            'starter' => 'battery-charging',
            'ac_compressor' => 'air-conditioner',
            'radiator' => 'radiator',
        ],
        'transmission' => [
            'gearbox' => 'car-shift-pattern',
            'clutch' => 'car-clutch',
            'drive_shafts' => 'axis-arrow',
            'differential' => 'cog',
        ],
        'lights' => [
            'headlight_left' => 'car-light-high',
            'headlight_right' => 'car-light-high',
            'tail_light_left' => 'car-light-dimmed',
            'tail_light_right' => 'car-light-dimmed',
            'fog_lights' => 'car-light-fog',
        ],
        'body' => [
            'door_front_left' => 'car-door',
            'door_front_right' => 'car-door',
            'door_rear_left' => 'car-door',
            'door_rear_right' => 'car-door',
            'hood' => 'car',
            'tailgate' => 'car-back',
            'bumper_front' => 'car',
            'bumper_rear' => 'car-back',
            'fender_left' => 'car-side',
            'fender_right' => 'car-side',
            'mirror_left' => 'mirror-rectangle',
            'mirror_right' => 'mirror-rectangle',
            'glass' => 'car-windshield',
        ],
        'interior' => [
            'seats' => 'car-seat',
            'dashboard' => 'view-dashboard',
            'steering_wheel' => 'steering',
        ],
        'wheels' => [
            'rims' => 'disc',
            'tires' => 'tire',
        ],
        'suspension' => [
            'shock_absorbers' => 'arrow-expand-vertical',
            'control_arms' => 'car-lifted-pickup',
            'steering_rack' => 'steering',
        ],
        'brakes' => [
            'calipers' => 'car-brake-hold',
            'abs_unit' => 'car-brake-abs',
        ],
        'electronics' => [
            'ecu' => 'chip',
            'radio' => 'radio',
            'instrument_panel' => 'speedometer',
        ],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::GROUPS)));
    }

    public static function known(mixed $code): bool
    {
        return is_string($code) && in_array($code, self::codes(), true);
    }

    public static function name(string $code): string
    {
        return __('parts.names.'.$code);
    }

    /** The name inside a sentence: "left headlight", but "ABS unit". */
    public static function nameInText(string $code): string
    {
        $name = self::name($code);

        return preg_match('/^\p{Lu}\p{Ll}/u', $name) === 1
            ? mb_strtolower(mb_substr($name, 0, 1)).mb_substr($name, 1)
            : $name;
    }

    public static function icon(string $code): string
    {
        foreach (self::GROUPS as $parts) {
            if (isset($parts[$code])) {
                return $parts[$code];
            }
        }

        return 'cog';
    }

    /** @return list<array{code: string, name: string, parts: list<array{code: string, name: string, icon: string}>}> */
    public static function options(): array
    {
        $groups = [];

        foreach (self::GROUPS as $group => $parts) {
            $groups[] = [
                'code' => $group,
                'name' => __('parts.groups.'.$group),
                'parts' => array_map(
                    fn (string $code, string $icon) => ['code' => $code, 'name' => self::name($code), 'icon' => $icon],
                    array_keys($parts),
                    $parts,
                ),
            ];
        }

        return $groups;
    }
}
