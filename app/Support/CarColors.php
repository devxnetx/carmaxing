<?php

namespace App\Support;

/**
 * The colors a seller picks from. An ad stores the Bulgarian name, as it did when the color was typed by hand,
 * so older ads, imports and app versions keep working. Any other text stays as the seller wrote it.
 */
final class CarColors
{
    /** @var array<string, string> */
    public const SWATCHES = [
        'black' => '#111827',
        'white' => '#ffffff',
        'gray' => '#6b7280',
        'silver' => '#c7ccd4',
        'blue' => '#1d4ed8',
        'red' => '#c81e1e',
        'green' => '#15803d',
        'brown' => '#78492a',
        'beige' => '#dcc9a3',
        'yellow' => '#facc15',
        'orange' => '#ea7317',
        'purple' => '#7e3aad',
    ];

    /** @return list<array{value: string, label: string, swatch: string}> */
    public static function options(): array
    {
        $options = [];

        foreach (self::SWATCHES as $key => $swatch) {
            $options[] = ['value' => self::name($key, 'bg'), 'label' => self::name($key), 'swatch' => $swatch];
        }

        return $options;
    }

    /** What is saved with the ad. */
    public static function stored(?string $text): ?string
    {
        $key = self::key($text);

        return $key === null ? $text : self::name($key, 'bg');
    }

    /** What a visitor reads, in the language of the page. */
    public static function label(?string $text): ?string
    {
        $key = self::key($text);

        return $key === null ? $text : self::name($key);
    }

    private static function key(?string $text): ?string
    {
        $text = mb_strtolower(trim((string) $text));

        foreach (array_keys(self::SWATCHES) as $key) {
            if ($text === mb_strtolower(self::name($key, 'bg')) || $text === mb_strtolower(self::name($key, 'en'))) {
                return $key;
            }
        }

        return null;
    }

    private static function name(string $key, ?string $locale = null): string
    {
        return (string) __('messages.car_colors.'.$key, [], $locale);
    }
}
