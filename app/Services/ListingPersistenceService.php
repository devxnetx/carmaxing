<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Support\ActingProfile;
use App\Support\LocationCatalog;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListingPersistenceService
{
    public function __construct(
        private ListingGeoService $listingGeo,
        private ImageProcessor $imageProcessor,
        private ListingShowService $listingShow,
    ) {}

    public function persist(Listing $listing, Request $request, ?User $actingUser = null): Listing
    {
        $this->prepareLocation($request);
        $this->prepareMileage($request);
        $this->prepareVin($request);
        $data = $request->validate($this->rules($request), [
            'mileage.max' => __('messages.mileage_max'),
            'price.max' => __('messages.price_max'),
            'engine_power_hp.max' => __('messages.engine_power_max'),
            'engine_displacement_cc.max' => __('messages.engine_displacement_max'),
            'doors.max' => __('messages.doors_max'),
            'seats.max' => __('messages.seats_max'),
        ]);

        $data = $this->applyPricingType($listing, $request, $data);

        $data['vin'] = VinDuplicate::normalize($data['vin'] ?? null);
        $data['has_vin'] = $request->boolean('has_vin');
        $data['video_url'] = VideoLink::normalize($data['video_url'] ?? null);
        $data['vr_url'] = VideoLink::cleanPageUrl($data['vr_url'] ?? null);
        $data['has_video'] = $data['video_url'] !== null;
        $data['has_vr360'] = $data['vr_url'] !== null;

        $location = LocationCatalog::normalizeListingLocation(
            $data['location_type'],
            isset($data['region_id']) ? (int) $data['region_id'] : null,
            $data['city'] ?? null,
            $data['country_code'] ?? null,
        );

        unset($data['location_type']);
        $data = array_merge($data, $location);
        $data['month'] = null;
        $data['description'] = RichText::sanitize($data['description'] ?? null);

        $previousPrice = $listing->exists && ! $listing->price_on_request ? (int) $listing->price : null;

        $listing->fill($data);
        $listing->latitude = null;
        $listing->longitude = null;

        if ($actingUser) {
            $company = ActingProfile::company($actingUser);
            $listing->user_id = $company ? $company->user_id : $actingUser->id;
            $listing->company_id = $company?->id;
        }

        $listing->save();

        $this->listingGeo->syncCoordinates($listing);

        if ($previousPrice !== null && ! $listing->price_on_request && (int) $listing->price !== $previousPrice) {
            ListingPriceChange::query()->create([
                'listing_id' => $listing->id,
                'old_price' => $previousPrice,
                'new_price' => (int) $listing->price,
            ]);
        }

        $listing->features()->sync($data['features'] ?? []);

        $this->syncListingImages($listing, $request);

        $this->listingShow->forget($listing);

        return $listing;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(Request $request): array
    {
        return [
            'brand_id' => ['required', 'exists:vehicle_brands,id'],
            'model_id' => ['required', 'exists:vehicle_models,id'],
            'car_variant' => ['nullable', 'string', 'max:120'],
            'ad_name' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'pricing_type' => ['nullable', 'in:fixed,negotiable,auction'],
            'price_on_request' => ['boolean'],
            'price' => [Rule::requiredIf($this->priceIsRequired($request)), 'nullable', 'integer', 'min:0', 'max:4294967295'],
            'currency' => ['required', 'in:EUR,BGN,USD'],
            'price_negotiable' => ['boolean'],
            'year' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'fuel_type' => ['nullable', 'string'],
            'engine_power_hp' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'engine_displacement_cc' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'transmission' => ['nullable', 'string'],
            'drivetrain' => ['nullable', 'string'],
            'body_type' => ['nullable', 'string'],
            'color_exterior' => ['nullable', 'string'],
            'color_interior' => ['nullable', 'string'],
            'doors' => ['nullable', 'integer', 'min:0', 'max:255'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:255'],
            'euro_standard' => ['nullable', 'string'],
            'registration_type' => ['nullable', 'string'],
            'vin' => ['nullable', 'string', 'max:17'],
            'location_type' => ['required', 'in:bg,abroad'],
            'region_id' => [Rule::requiredIf($request->input('location_type') === 'bg'), 'nullable', 'exists:regions,id'],
            'city' => [Rule::requiredIf($request->input('location_type') === 'bg'), 'nullable', 'string', 'max:100'],
            'country_code' => [
                Rule::requiredIf($request->input('location_type') === 'abroad'),
                'nullable',
                'string',
                Rule::in(LocationCatalog::abroadCountryCodes()),
            ],
            'condition' => ['nullable', 'in:new,used'],
            'warranty_until' => ['nullable', 'date'],
            'first_registration_date' => ['nullable', 'date'],
            'wltp_consumption' => ['nullable', 'numeric'],
            'battery_capacity_kwh' => ['nullable', 'numeric'],
            'has_vin' => ['boolean'],
            'video_url' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && VideoLink::normalize(is_string($value) ? $value : null) === null) {
                    $fail(__('messages.video_url_invalid'));
                }
            }],
            'vr_url' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) {
                if (filled($value) && VideoLink::cleanPageUrl(is_string($value) ? $value : null) === null) {
                    $fail(__('messages.vr_url_invalid'));
                }
            }],
            'features' => ['nullable', 'array'],
            'features.*' => ['exists:vehicle_features,id'],
            'images' => ['nullable', 'array', 'max:20'],
            'images.*' => ['image', 'max:5120'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer', 'exists:listing_images,id'],
            'photo_order' => ['nullable', 'array', 'max:20'],
            'photo_order.*' => ['string', 'max:20'],
        ];
    }

    private function prepareVin(Request $request): void
    {
        if (! $request->exists('vin')) {
            return;
        }

        $request->merge([
            'vin' => VinDuplicate::normalize(is_string($request->input('vin')) ? $request->input('vin') : null),
        ]);
    }

    private function prepareMileage(Request $request): void
    {
        if (! $request->exists('mileage')) {
            return;
        }

        $value = $request->input('mileage');

        if ($value === null || $value === '') {
            return;
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            if ($value > 9999999) {
                $request->merge(['mileage' => '10000000']);

                return;
            }

            if ($value < 0) {
                return;
            }

            $request->merge(['mileage' => (int) round($value)]);

            return;
        }

        if (! is_string($value)) {
            return;
        }

        $cleaned = str_replace(["\u{00A0}", ' '], '', trim($value));

        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $cleaned) === 1) {
            $cleaned = str_replace([',', '.'], '', $cleaned);
        }

        $request->merge(['mileage' => $cleaned]);
    }

    private function priceIsRequired(Request $request): bool
    {
        $type = $this->resolvedPricingType($request);

        return $type !== 'negotiable';
    }

    private function resolvedPricingType(Request $request): string
    {
        $type = (string) $request->input('pricing_type', '');

        if (in_array($type, ['fixed', 'negotiable', 'auction'], true)) {
            return $type;
        }

        return $request->boolean('price_on_request') ? 'negotiable' : 'fixed';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyPricingType(Listing $listing, Request $request, array $data): array
    {
        $type = $this->resolvedPricingType($request);
        $data['pricing_type'] = $type;

        if ($type === 'negotiable') {
            $data['price'] = 0;
            $data['price_on_request'] = true;
            $data['price_negotiable'] = true;
            $data['auction_start_price'] = null;
            $data['auction_ends_at'] = null;
            $data['accepted_bid_id'] = null;

            return $data;
        }

        $data['price_on_request'] = false;
        $data['price_negotiable'] = false;

        if ($type === 'auction') {
            $start = (int) ($data['price'] ?? 0);
            $hasBids = $listing->exists && $listing->bids()->exists();
            $data['auction_start_price'] = $hasBids
                ? (int) ($listing->auction_start_price ?: $start)
                : $start;

            if ($listing->accepted_bid_id) {
                $listing->loadMissing('acceptedBid');
                $data['price'] = (int) ($listing->acceptedBid->amount ?? $listing->price);
            } else {
                $highest = $hasBids ? (int) $listing->bids()->max('amount') : 0;
                $data['price'] = max($data['auction_start_price'], $highest);
            }

            if ($listing->pricing_type !== 'auction' || $listing->auction_ends_at === null) {
                $data['auction_ends_at'] = now()->addDays(14);
            } else {
                $data['auction_ends_at'] = $listing->auction_ends_at;
            }

            return $data;
        }

        $data['auction_start_price'] = null;
        $data['auction_ends_at'] = null;
        $data['accepted_bid_id'] = null;

        return $data;
    }

    private function prepareLocation(Request $request): void
    {
        if ($request->input('location_type') !== 'bg') {
            return;
        }

        $city = (string) $request->input('city', '');

        if (! str_contains($city, '::')) {
            return;
        }

        [$regionId, $name] = explode('::', $city, 2);
        $request->merge([
            'region_id' => (int) $regionId,
            'city' => $name,
        ]);
    }

    private function syncListingImages(Listing $listing, Request $request): void
    {
        $tokens = array_values(array_filter(
            $request->input('photo_order', []),
            fn ($token) => is_string($token) && $token !== '',
        ));
        $files = array_values(array_filter($request->file('images', []) ?? []));
        $ordered = $request->boolean('photo_order_submitted')
            && ($tokens !== [] || $request->boolean('photos_cleared'));

        if (! $ordered) {
            $this->removeListingImages($listing, $request->input('remove_images', []));
            $this->storeListingImages($listing, $files);

            return;
        }

        if ($tokens === []) {
            $listing->images()->get()->each(function ($image) {
                $image->deleteFiles();
                $image->delete();
            });
            $this->storeListingImages($listing, $files);

            return;
        }

        $keptIds = [];

        foreach ($tokens as $token) {
            if (preg_match('/^e-(\d+)$/', (string) $token, $matches) === 1) {
                $keptIds[] = (int) $matches[1];
            }
        }

        $listing->images()->whereNotIn('id', $keptIds === [] ? [0] : $keptIds)->get()->each(function ($image) {
            $image->deleteFiles();
            $image->delete();
        });

        $uploaded = [];

        foreach ($files as $index => $file) {
            $uploaded[$index] = $this->storeOneListingImage($listing, $file, 0, false);
        }

        $position = 1;

        foreach ($tokens as $token) {
            $image = null;

            if (preg_match('/^e-(\d+)$/', (string) $token, $matches) === 1) {
                $image = $listing->images()->whereKey((int) $matches[1])->first();
            } elseif (preg_match('/^n-(\d+)$/', (string) $token, $matches) === 1) {
                $image = $uploaded[(int) $matches[1]] ?? null;
            }

            if (! $image) {
                continue;
            }

            $image->update([
                'sort_order' => $position,
                'is_primary' => $position === 1,
            ]);
            $position++;
        }
    }

    private function storeListingImages(Listing $listing, array $files): void
    {
        $sortOrder = (int) $listing->images()->max('sort_order');
        $needsPrimary = $listing->images()->where('is_primary', true)->doesntExist();
        $isFirstNew = true;

        foreach ($files as $file) {
            if (! $file) {
                continue;
            }

            $sortOrder++;
            $created = $this->storeOneListingImage($listing, $file, $sortOrder, $needsPrimary && $isFirstNew);

            if ($created) {
                $isFirstNew = false;
            }
        }
    }

    private function storeOneListingImage(Listing $listing, mixed $file, int $sortOrder, bool $primary): ?ListingImage
    {
        if (! $file) {
            return null;
        }

        try {
            $listing->loadMissing('company');
            $processed = $this->imageProcessor->processUpload(
                $file,
                "listings/{$listing->id}",
                config('images.listing'),
                $listing->company?->watermark_photos !== false,
            );
        } catch (\Throwable) {
            return null;
        }

        return $listing->images()->create([
            ...$processed,
            'sort_order' => $sortOrder,
            'is_primary' => $primary,
        ]);
    }

    private function removeListingImages(Listing $listing, array $imageIds): void
    {
        if ($imageIds === []) {
            return;
        }

        $images = $listing->images()->whereIn('id', $imageIds)->get();

        foreach ($images as $image) {
            $image->deleteFiles();
            $image->delete();
        }

        if ($listing->images()->where('is_primary', true)->doesntExist()) {
            $first = $listing->images()->orderBy('sort_order')->first();
            $first?->update(['is_primary' => true]);
        }
    }
}
