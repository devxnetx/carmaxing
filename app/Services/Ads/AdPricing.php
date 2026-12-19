<?php

namespace App\Services\Ads;

use App\Services\PlatformSettings;

class AdPricing
{
    public const CPM_CENTS = 'ad_cpm_cents';

    public const DISCOUNT_STEP = 'ad_discount_step_percent';

    /** @var array<int, int> */
    public const PACKS = [10000, 20000, 30000, 40000, 50000];

    public function __construct(private PlatformSettings $settings) {}

    public function cpmCents(): int
    {
        return max(0, (int) $this->settings->get(self::CPM_CENTS, '1000'));
    }

    public function discountStepPercent(): int
    {
        return min(30, max(0, (int) $this->settings->get(self::DISCOUNT_STEP, '5')));
    }

    public function set(int $cpmCents, int $discountStepPercent): void
    {
        $this->settings->set(self::CPM_CENTS, (string) $cpmCents);
        $this->settings->set(self::DISCOUNT_STEP, (string) min(30, max(0, $discountStepPercent)));
    }

    public function discountPercent(int $impressions): int
    {
        $steps = max(0, intdiv($impressions, 10000) - 1);

        return min(90, $steps * $this->discountStepPercent());
    }

    public function priceCents(int $impressions): int
    {
        $gross = intdiv($impressions, 1000) * $this->cpmCents();

        return (int) round($gross * (100 - $this->discountPercent($impressions)) / 100);
    }

    /** @return array<int, array{impressions: int, discount_percent: int, price_cents: int}> */
    public function quotes(): array
    {
        return array_map(fn (int $impressions) => [
            'impressions' => $impressions,
            'discount_percent' => $this->discountPercent($impressions),
            'price_cents' => $this->priceCents($impressions),
        ], self::PACKS);
    }
}
