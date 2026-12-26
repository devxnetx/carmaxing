<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ListingPriceChange;
use App\Models\User;
use App\Models\VehicleModification;
use App\Support\ActingProfile;
use App\Support\AdFacts;
use App\Support\AuctionIdentity;
use App\Support\CarColors;
use App\Support\ListingFields;
use App\Support\LocationCatalog;
use App\Support\Mileage;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListingPersistenceService
{
    /** @var list<string> */
    public array $photoErrors = [];

    public function __construct(
        private ListingGeoService $listingGeo,
        private ImageProcessor $imageProcessor,
        private ListingShowService $listingShow,
        private VehicleModifications $modifications,
        private PartsForSale $partsForSale,
    ) {}

    public function persist(Listing $listing, Request $request, ?User $actingUser = null): Listing
    {
        $this->prepareLocation($request);
        Mileage::prepare($request);
        $this->prepareVin($request);
        $data = $request->validate($this->rules($request, $listing), [
            ...ListingFields::customNameMessages(),
            ...ListingFields::requiredMessages(),
            'mileage.max' => __('messages.mileage_max'),
            'currency.in' => __('messages.currency_euro_only'),
            'price.max' => __('messages.price_max'),
            'engine_power_hp.max' => __('messages.engine_power_max'),
            'engine_displacement_cc.max' => __('messages.engine_displacement_max'),
            'doors.max' => __('messages.doors_max'),
            'seats.max' => __('messages.seats_max'),
            'fuel_type.in' => __('messages.value_not_allowed'),
            'transmission.in' => __('messages.value_not_allowed'),
            'drivetrain.in' => __('messages.value_not_allowed'),
            'body_type.in' => __('messages.value_not_allowed'),
            'euro_standard.in' => __('messages.value_not_allowed'),
            'registration_type.in' => __('messages.value_not_allowed'),
        ]);

        $this->confirmUnlikelyValues($listing, $request);
        $this->partsForSale->check($listing, $request, $actingUser);

        $data = ListingFields::keepCustomNames($data);
        $data['vin'] = VinDuplicate::normalize($data['vin'] ?? null);
        $data = $this->withModification($listing, $data);
        unset($data['parts']);
        $data['for_parts'] = $this->partsForSale->wanted($listing, $request);
        $data['pricing_type'] = $this->resolvedPricingType($request);
        AuctionIdentity::assertUnchanged($listing, $data, priceMeansStart: true);
        $data = $this->applyPricingType($listing, $request, $data);
        $data['has_vin'] = $data['vin'] !== null;
        $data['color_exterior'] = CarColors::stored($data['color_exterior'] ?? null);
        $data['color_interior'] = CarColors::stored($data['color_interior'] ?? null);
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

        $previousPrice = ListingPriceChange::priceBefore($listing);

        $listing->fill($data);
        $listing->latitude = null;
        $listing->longitude = null;

        if ($actingUser) {
            $company = ActingProfile::company($actingUser);
            $listing->user_id = $company ? $company->user_id : $actingUser->id;
            $listing->company_id = $company?->id;
        }

        $listing->save();

        if (! $listing->isAuction()) {
            app(AuctionRestart::class)->dropBids($listing, 'dropped');
        }

        $this->listingGeo->syncCoordinates($listing);

        ListingPriceChange::record($listing, $previousPrice);

        $listing->features()->sync($data['features'] ?? []);
        $this->partsForSale->save($listing, $request);

        $isNew = $listing->wasRecentlyCreated;
        $this->syncListingImages($listing, $request);

        // None of the photos could be used, so the ad would go out without one.
        if ($isNew && $listing->images()->doesntExist()) {
            $listing->delete();

            throw ValidationException::withMessages(['images' => $this->photoErrors ?: __('messages.form_required.images')]);
        }

        if ($this->photoErrors !== []) {
            session()->flash('photo_errors', $this->photoErrors);
        }

        $this->listingShow->forget($listing);

        return $listing;
    }

    /**
     * Keeps the name and the generation with the ad. One of another car is dropped, not refused:
     * the seller changed the car after picking it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withModification(Listing $listing, array $data): array
    {
        $sameCar = (int) $listing->model_id === (int) $data['model_id'] && (int) $listing->year === (int) $data['year'];

        // An older app version doesn't send it, so what is saved stays.
        if (! array_key_exists('modification_id', $data) && $sameCar) {
            return $data;
        }

        $picked = filled($data['modification_id'] ?? null) ? VehicleModification::query()->find((int) $data['modification_id']) : null;
        $picked = $this->modifications->fits($picked, (int) $data['model_id']) ? $picked : null;

        return [
            ...$data,
            'modification_id' => $picked?->id,
            'modification_name' => $picked?->name,
            'generation' => $picked?->generation,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(Request $request, Listing $listing): array
    {
        $forParts = $this->partsForSale->wanted($listing, $request);

        return [
            'brand_id' => ['required', 'exists:vehicle_brands,id'],
            'model_id' => ['required', 'exists:vehicle_models,id', ListingFields::modelRule((int) $request->input('brand_id'))],
            ...ListingFields::customNameRules($request),
            'car_variant' => ['nullable', 'string', 'max:120'],
            'modification_id' => ['nullable', 'integer'],
            'ad_name' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'pricing_type' => ['nullable', 'in:fixed,negotiable,auction'],
            'price_on_request' => ['boolean'],
            'price' => [Rule::requiredIf($this->priceIsRequired($request)), 'nullable', 'integer', 'min:0', 'max:4294967295'],
            'currency' => ['required', 'in:EUR'],
            'price_negotiable' => ['boolean'],
            'year' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'mileage' => [Rule::requiredIf(AdFacts::required($listing, 'mileage', $forParts)), 'nullable', 'integer', 'min:0', 'max:9999999'],
            'fuel_type' => [Rule::requiredIf(AdFacts::required($listing, 'fuel_type', $forParts)), ...ListingFields::rule(ListingFields::FUELS)],
            'engine_power_hp' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'engine_displacement_cc' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'transmission' => [Rule::requiredIf(AdFacts::required($listing, 'transmission', $forParts)), ...ListingFields::rule(ListingFields::TRANSMISSIONS)],
            'drivetrain' => ListingFields::rule(ListingFields::DRIVETRAINS),
            'body_type' => ListingFields::rule(ListingFields::BODIES),
            'color_exterior' => ['nullable', 'string', 'max:50'],
            'color_interior' => ['nullable', 'string', 'max:50'],
            'doors' => ['nullable', 'integer', 'min:0', 'max:255'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:255'],
            'euro_standard' => ListingFields::rule(ListingFields::EUROS),
            'registration_type' => ListingFields::rule(ListingFields::REGISTRATIONS),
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
            'images' => [Rule::requiredIf($this->photoIsMissing($listing, $request)), 'nullable', 'array', 'max:20'],
            'images.*' => ['file', 'max:30720'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer', 'exists:listing_images,id'],
            'photo_order' => ['nullable', 'array', 'max:40'],
            'photo_order.*' => ['string', 'max:20'],
            ...$this->partsForSale->rules($forParts),
        ];
    }

    /** Counts the photos that would be left on the ad after saving. */
    private function photoIsMissing(Listing $listing, Request $request): bool
    {
        if (! AdFacts::photoRequired($listing)) {
            return false;
        }

        if (! $listing->exists) {
            return true;
        }

        $kept = $listing->images()->pluck('id');
        $order = array_filter((array) $request->input('photo_order', []), 'is_string');

        if ($request->boolean('photo_order_submitted') && ($order !== [] || $request->boolean('photos_cleared'))) {
            return $kept->every(fn (int $id) => ! in_array('e-'.$id, $order, true));
        }

        return $kept->diff(array_map('intval', (array) $request->input('remove_images', [])))->isEmpty();
    }

    /** A price of 1 euro is usually a typing mistake, so the seller has to say that it is right. */
    private function confirmUnlikelyValues(Listing $listing, Request $request): void
    {
        $type = $this->resolvedPricingType($request);
        $price = (int) $request->input('price');
        $mileage = (int) $request->input('mileage');
        $samePrice = $listing->exists && $price === (int) ($type === 'auction' ? $listing->auction_start_price : $listing->price);
        $asked = [];

        if (AdFacts::mileageIsUnlikely($mileage) && $mileage !== (int) $listing->mileage && ! $request->boolean('confirm_mileage')) {
            $asked['confirm_mileage'] = __('messages.form_required.confirm_mileage');
        }

        if (AdFacts::priceIsUnlikely($price, $type) && ! $samePrice && ! $request->boolean('confirm_price')) {
            $asked['confirm_price'] = __('messages.form_required.confirm_price');
        }

        if ($asked !== []) {
            throw ValidationException::withMessages($asked);
        }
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
                $data['auction_ends_at'] = now()->addDays(AuctionRestart::DAYS);
                // A new auction sends its own "ending soon" and "ended" emails.
                $data['auction_ending_notified_at'] = null;
                $data['auction_closed_notified_at'] = null;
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
        $room = max(0, 20 - count($keptIds));
        $accepted = 0;

        foreach ($files as $index => $file) {
            if ($accepted >= $room) {
                $this->rememberPhotoError($this->uploadName($file), 'photo_limit');
                $uploaded[$index] = null;

                continue;
            }

            $uploaded[$index] = $this->storeOneListingImage($listing, $file, 0, false);

            if ($uploaded[$index]) {
                $accepted++;
            }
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
        $room = max(0, 20 - $listing->images()->count());
        $accepted = 0;

        foreach ($files as $file) {
            if (! $file) {
                continue;
            }

            if ($accepted >= $room) {
                $this->rememberPhotoError($this->uploadName($file), 'photo_limit');

                continue;
            }

            $sortOrder++;
            $created = $this->storeOneListingImage($listing, $file, $sortOrder, $needsPrimary && $isFirstNew);

            if ($created) {
                $isFirstNew = false;
                $accepted++;
            }
        }
    }

    private function storeOneListingImage(Listing $listing, mixed $file, int $sortOrder, bool $primary): ?ListingImage
    {
        if (! $file) {
            return null;
        }

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            $this->rememberPhotoError($this->uploadName($file), 'photo_unreadable');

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
        } catch (PhotoException $exception) {
            $this->rememberPhotoError($this->uploadName($file), $exception->translationKey);

            return null;
        } catch (\Throwable) {
            $this->rememberPhotoError($this->uploadName($file), 'photo_unreadable');

            return null;
        }

        return $listing->images()->create([
            ...$processed,
            'sort_order' => $sortOrder,
            'is_primary' => $primary,
        ]);
    }

    private function uploadName(mixed $file): string
    {
        $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : '';
        $name = basename(str_replace('\\', '/', $name));

        return trim($name);
    }

    private function rememberPhotoError(string $name, string $key): void
    {
        $label = $name !== '' ? $name : __('messages.photo_unnamed');

        $this->photoErrors[] = __('messages.photo_failed', [
            'name' => mb_substr($label, 0, 80),
            'reason' => __('messages.'.$key),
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
