<?php

namespace App\Support;

use App\Services\PlatformSettings;

class LeasingEstimate
{
    /**
     * What the calculator starts with. The buyer can change all of it except the limits.
     *
     * @return array{min_months: int, max_months: int, default_months: int, default_down_payment_percent: int, default_annual_rate: float, max_annual_rate: float}
     */
    public static function settings(): array
    {
        return [
            'min_months' => (int) config('leasing.min_months'),
            'max_months' => (int) config('leasing.max_months'),
            'default_months' => (int) config('leasing.default_months'),
            'default_down_payment_percent' => (int) config('leasing.default_down_payment_percent'),
            'default_annual_rate' => app(PlatformSettings::class)->leasingAnnualRate(),
            'max_annual_rate' => (float) config('leasing.max_annual_rate'),
        ];
    }

    /**
     * The monthly payment that the leasing calculator shows when it opens.
     *
     * @return array{monthly: int, months: int, percent: int, rate: float}|null
     */
    public static function opening(int $price): ?array
    {
        if ($price <= 0) {
            return null;
        }

        $settings = self::settings();
        $percent = $settings['default_down_payment_percent'];
        $months = $settings['default_months'];

        return [
            'monthly' => self::monthly($price - (int) round($price * $percent / 100), $settings['default_annual_rate'], $months),
            'months' => $months,
            'percent' => $percent,
            'rate' => $settings['default_annual_rate'],
        ];
    }

    /** Equal monthly payments. The same formula is in resources/js/app.js and in the phone app. */
    public static function monthly(int $principal, float $annualRate, int $months): int
    {
        $rate = $annualRate / 100 / 12;

        if ($rate <= 0) {
            return (int) round($principal / $months);
        }

        $factor = (1 + $rate) ** $months;

        return (int) round($principal * $rate * $factor / ($factor - 1));
    }
}
