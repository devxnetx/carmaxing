<?php

namespace App\Support;

class LeasingEstimate
{
    public const MONTHS = 60;

    /**
     * The monthly payment that the leasing calculator shows when it opens.
     *
     * @return array{monthly: int, months: int, percent: int}|null
     */
    public static function opening(int $price): ?array
    {
        $bank = config('leasing.banks.0');
        $percent = (int) config('leasing.default_down_payment_percent', 20);

        if ($price <= 0 || ! $bank || $bank['annual_rate'] <= 0) {
            return null;
        }

        $principal = $price - (int) round($price * $percent / 100);
        $rate = $bank['annual_rate'] / 100 / 12;
        $factor = (1 + $rate) ** self::MONTHS;

        return [
            'monthly' => (int) round($principal * $rate * $factor / ($factor - 1)),
            'months' => self::MONTHS,
            'percent' => $percent,
        ];
    }
}
