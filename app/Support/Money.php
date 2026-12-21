<?php

namespace App\Support;

final class Money
{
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

        return self::euros($netCents).' + '.$rate.'% VAT ('.self::euros($grossCents).' total)';
    }
}
