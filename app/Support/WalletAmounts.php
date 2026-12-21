<?php

namespace App\Support;

final class WalletAmounts
{
    public const MIN_CENTS = 3000;

    public const MAX_CENTS = 500000;

    /** @var list<int> */
    public const PRESETS = [3000, 5000, 10000, 20000];

    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return self::bounds($value);
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $raw = str_replace([' ', ','], ['', '.'], trim((string) $value));

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '0');
        $cents = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return self::bounds($cents);
    }

    private static function bounds(int $cents): ?int
    {
        if ($cents < self::MIN_CENTS || $cents > self::MAX_CENTS) {
            return null;
        }

        return $cents;
    }
}
