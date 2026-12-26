<?php

namespace App\Support;

use App\Enums\ListingStatus;
use App\Models\Listing;
use Illuminate\Support\Collection;

class ComparePresenter
{
    /**
     * The whole table for the website and the app: facts first, then the equipment.
     * Values follow the order of the cars. Equipment is true or false. A row "differs"
     * when two cars have different known values. A missing value is not a difference.
     *
     * @param  Collection<int, Listing>  $listings
     * @return list<array{label: string, rows: list<array{label: string, values: list<string|bool|null>, differs: bool}>}>
     */
    public static function sections(Collection $listings): array
    {
        $sections = [];

        foreach (self::specSections() as $section) {
            $rows = [];

            foreach ($section['rows'] as $row) {
                $values = $listings->map(fn (Listing $listing) => filled($value = $row['value']($listing)) ? (string) $value : null)->values()->all();
                $known = array_unique(array_filter($values, fn ($value) => $value !== null));

                if ($known !== []) {
                    // Every car has its own VIN, so a mark there says nothing.
                    $differs = count($known) > 1 && ($row['mark'] ?? true);
                    $rows[] = ['label' => $row['label'], 'values' => $values, 'differs' => $differs];
                }
            }

            $sections[] = ['label' => $section['label'], 'rows' => $rows];
        }

        foreach (self::featureSections($listings) as $category) {
            $sections[] = [
                'label' => $category['name'],
                'rows' => array_map(fn (array $feature) => [
                    'label' => $feature['name'],
                    'values' => $values = $listings->map(fn (Listing $listing) => $feature['presence'][$listing->id])->values()->all(),
                    'differs' => count(array_unique($values)) > 1,
                ], $category['features']),
            ];
        }

        return array_values(array_filter($sections, fn (array $section) => $section['rows'] !== []));
    }

    /** What to write on a car that can't be bought any more. Null while the ad is running. */
    public static function unavailableLabel(Listing $listing): ?string
    {
        return match ($listing->status) {
            ListingStatus::Sold => __('messages.compare_sold'),
            ListingStatus::Archived => __('messages.compare_unavailable'),
            default => null,
        };
    }

    /** @return list<array{label: string, rows: list<array{label: string, value: callable, mark?: bool}>}> */
    private static function specSections(): array
    {
        return [
            [
                'label' => __('messages.basic_data'),
                'rows' => [
                    ['label' => __('messages.price'), 'value' => fn (Listing $l) => self::priceLabel($l)],
                    ['label' => __('messages.brand'), 'value' => fn (Listing $l) => $l->brandLabel()],
                    ['label' => __('messages.model'), 'value' => fn (Listing $l) => $l->modelLabel()],
                    ['label' => __('messages.year'), 'value' => fn (Listing $l) => (string) $l->year],
                    ['label' => __('messages.mileage'), 'value' => fn (Listing $l) => $l->mileage ? number_format($l->mileage).' '.__('messages.km') : null],
                    ['label' => __('messages.fuel_type'), 'value' => fn (Listing $l) => ListingPresenter::fuelLabel($l->fuel_type)],
                    ['label' => __('messages.power'), 'value' => fn (Listing $l) => $l->engine_power_hp ? $l->engine_power_hp.' '.__('messages.hp') : null],
                    ['label' => __('messages.displacement'), 'value' => fn (Listing $l) => $l->engine_displacement_cc ? $l->engine_displacement_cc.' '.__('messages.cc') : null],
                    ['label' => __('messages.transmission'), 'value' => fn (Listing $l) => ListingPresenter::transmissionLabel($l->transmission)],
                    ['label' => __('messages.drivetrain'), 'value' => fn (Listing $l) => ListingPresenter::drivetrainLabel($l->drivetrain)],
                    ['label' => __('messages.body_type'), 'value' => fn (Listing $l) => ListingPresenter::bodyLabel($l->body_type)],
                    ['label' => __('messages.location'), 'value' => fn (Listing $l) => $l->locationLabel()],
                ],
            ],
            [
                'label' => __('messages.specifications'),
                'rows' => [
                    ['label' => __('messages.color'), 'value' => fn (Listing $l) => CarColors::label($l->color_exterior)],
                    ['label' => __('messages.interior'), 'value' => fn (Listing $l) => CarColors::label($l->color_interior)],
                    ['label' => __('messages.doors'), 'value' => fn (Listing $l) => $l->doors ? (string) $l->doors : null],
                    ['label' => __('messages.seats'), 'value' => fn (Listing $l) => $l->seats ? (string) $l->seats : null],
                    ['label' => __('messages.euro_standard'), 'value' => fn (Listing $l) => ListingPresenter::euroLabel($l->euro_standard)],
                    ['label' => __('messages.registration_type'), 'value' => fn (Listing $l) => ListingPresenter::registrationLabel($l->registration_type)],
                    ['label' => __('messages.condition'), 'value' => fn (Listing $l) => match ($l->condition) {
                        'new' => __('messages.condition_new'),
                        'used' => __('messages.condition_used'),
                        default => null,
                    }],
                    ['label' => __('messages.vin'), 'value' => fn (Listing $l) => $l->vin, 'mark' => false],
                    ['label' => __('messages.wltp_consumption'), 'value' => fn (Listing $l) => $l->wltp_consumption ? $l->wltp_consumption.' '.__('messages.consumption_unit') : null],
                    ['label' => __('messages.battery_capacity'), 'value' => fn (Listing $l) => $l->battery_capacity_kwh ? $l->battery_capacity_kwh.' kWh' : null],
                    ['label' => __('messages.warranty'), 'value' => fn (Listing $l) => $l->warranty_until?->format('d.m.Y')],
                    ['label' => __('messages.first_registration'), 'value' => fn (Listing $l) => $l->first_registration_date?->format('d.m.Y')],
                    ['label' => __('messages.seller_info'), 'value' => fn (Listing $l) => $l->company?->name ?? __('messages.private_seller')],
                ],
            ],
        ];
    }

    /**
     * @param  Collection<int, Listing>  $listings
     * @return list<array{name: string, sort_order: int, features: list<array{name: string, presence: array<int, bool>}>}>
     */
    private static function featureSections(Collection $listings): array
    {
        if ($listings->isEmpty()) {
            return [];
        }

        $features = $listings
            ->flatMap(fn (Listing $listing) => $listing->features)
            ->unique('id')
            ->sortBy([
                fn ($feature) => $feature->category?->sort_order ?? 999,
                fn ($feature) => $feature->sort_order,
                fn ($feature) => $feature->name,
            ])
            ->values();

        return $features
            ->groupBy(fn ($feature) => $feature->category_id)
            ->map(function (Collection $categoryFeatures) use ($listings) {
                $category = $categoryFeatures->first()->category;

                return [
                    'name' => $category?->name ?? __('messages.features'),
                    'sort_order' => $category?->sort_order ?? 999,
                    'features' => $categoryFeatures->map(function ($feature) use ($listings) {
                        $presence = [];
                        foreach ($listings as $listing) {
                            $presence[$listing->id] = $listing->features->contains('id', $feature->id);
                        }

                        return [
                            'name' => $feature->name,
                            'presence' => $presence,
                        ];
                    })->values()->all(),
                ];
            })
            ->sortBy('sort_order')
            ->values()
            ->all();
    }

    private static function priceLabel(Listing $listing): string
    {
        if ($listing->isAuction()) {
            return number_format($listing->currentPriceAmount()).' '.__('messages.eur').' ('.__('messages.auction_badge').')';
        }

        if ($listing->showsNegotiablePrice()) {
            return __('messages.pricing_negotiable');
        }

        return number_format($listing->price).' '.__('messages.eur');
    }
}
