<?php

namespace App\Support;

final class Money
{
    /** The lev was replaced by the euro at this fixed rate. */
    public const LEVA_PER_EURO = 1.95583;

    /** Whole euro for a price written in euro or leva, or null for any other currency. */
    public static function wholeEuros(int $amount, string $currency): ?int
    {
        return match (strtoupper($currency)) {
            'EUR' => $amount,
            'BGN' => (int) round($amount / self::LEVA_PER_EURO),
            default => null,
        };
    }

    public static function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function euros(int $cents): string
    {
        if ($cents < 0) {
            return '-€'.self::amount(abs($cents));
        }

        return '€'.self::amount($cents);
    }

    public static function quote(int $netCents, int $vatCents, int $grossCents, int $rate): string
    {
        if ($rate === 0) {
            return self::euros($grossCents);
        }

        return __('messages.price_with_vat', [
            'net' => self::euros($netCents),
            'rate' => $rate,
            'gross' => self::euros($grossCents),
        ]);
    }
}
