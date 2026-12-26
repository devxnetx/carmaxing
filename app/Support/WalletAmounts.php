<?php

namespace App\Support;

use App\Models\User;

final class WalletAmounts
{
    public const MIN_CENTS = 3000;

    public const PRIVATE_MIN_CENTS = 1000;

    public const MAX_CENTS = 500000;

    /** @var list<int> */
    public const PRESETS = [3000, 5000, 10000, 20000];

    /** @var list<int> */
    public const PRIVATE_PRESETS = [1000, 2000, 3000, 5000];

    public static function minimum(?User $user = null): int
    {
        return $user && ! $user->isCompany() ? self::PRIVATE_MIN_CENTS : self::MIN_CENTS;
    }

    /** @return list<int> */
    public static function presets(?User $user = null): array
    {
        return $user && ! $user->isCompany() ? self::PRIVATE_PRESETS : self::PRESETS;
    }

    public static function fromCents(int $cents, ?User $user = null): ?int
    {
        return self::bounds($cents, $user);
    }

    /** An amount in euros, as a person types it: "50", "49.90" or "49,90". A JSON number is euros too. */
    public static function parse(mixed $value, ?User $user = null): ?int
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $raw = str_replace([' ', ','], ['', '.'], trim((string) $value));

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $raw)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '0');
        $cents = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return self::bounds($cents, $user);
    }

    private static function bounds(int $cents, ?User $user): ?int
    {
        if ($cents < self::minimum($user) || $cents > self::MAX_CENTS) {
            return null;
        }

        return $cents;
    }
}
