<?php

namespace App\Http\Controllers\Api;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\VehicleBrand;
use App\Services\ListingLifecycle;
use App\Support\AuctionIdentity;
use App\Support\HtmlToPlainText;
use App\Support\ListingFields;
use App\Support\LocationCatalog;
use App\Support\Mileage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListingApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Company $company */
        $company = $request->attributes->get('company');

        $perPage = min($request->integer('per_page', 25), config('api.max_per_page', 50));

        $listings = Listing::query()
            ->where('company_id', $company->id)
            ->with(['brand', 'model.parent', 'features', 'images'])
            ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->filled('ad_number'), fn ($q) => $q->where('ad_number', $request->integer('ad_number')))
            ->when($request->filled('external_id'), fn ($q) => $q->where('external_id', $request->input('external_id')))
            ->latest()
            ->paginate($perPage);

        return response()->json($listings);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $company = $request->attributes->get('company');

        $listing = Listing::query()
            ->where('company_id', $company->id)
            ->where(function ($q) use ($id) {
                $q->where('id', $id)
                    ->orWhere('external_id', $id)
                    ->orWhere('ad_number', is_numeric($id) ? (int) $id : -1);
            })
            ->with(['brand', 'model.parent', 'features', 'images'])
            ->firstOrFail();

        return response()->json(['data' => $listing]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $request->attributes->get('company');
        $data = $this->validateListing($request);
        $this->assertModelBrand($data);

        if ($this->dailyListingLimitExceeded($company->id)) {
            return response()->json([
                'message' => 'Daily listing creation limit reached.',
                'limit' => config('api.listings_per_day'),
            ], 429);
        }

        if (! empty($data['external_id'])) {
            $existing = Listing::query()
                ->where('company_id', $company->id)
                ->where('external_id', $data['external_id'])
                ->first();

            if ($existing) {
                return response()->json(['message' => 'Listing with this external_id already exists. Use PUT to update.'], 409);
            }
        }

        $listing = new Listing($data);
        $listing->user_id = $company->user_id;
        $listing->company_id = $company->id;
        $listing->status = ListingStatus::Published;
        $listing->published_at = now();
        $listing->save();
        app(ListingLifecycle::class)->ensureClock($listing);

        $this->syncRelations($listing, $data);

        return response()->json(['data' => $listing->load(['brand', 'model', 'features'])], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $company = $request->attributes->get('company');

        $listing = $this->findCompanyListing($company->id, $id);

        $data = $this->validateListing($request, partial: true);
        $this->assertModelBrand($data, $listing);
        AuctionIdentity::assertUnchanged($listing, $data);
        $previousPrice = ListingPriceChange::priceBefore($listing);
        $listing->fill($data);
        $listing->save();
        $this->syncRelations($listing, $data);
        ListingPriceChange::record($listing, $previousPrice);

        return response()->json(['data' => $listing->fresh(['brand', 'model', 'features'])]);
    }

    public function archive(Request $request, string $id): JsonResponse
    {
        $company = $request->attributes->get('company');

        $listing = $this->findCompanyListing($company->id, $id);

        $listing->archive($request->string('cancel_reason')->toString());

        return response()->json(['data' => $listing, 'message' => 'Listing archived.']);
    }

    public function catalog(): JsonResponse
    {
        return response()->json([
            'brands' => VehicleBrand::query()->with(['models' => fn ($q) => $q->with('children')])->orderBy('is_other')->orderBy('name')->get(),
            'fuel_types' => array_keys(ListingFields::FUELS),
            'transmissions' => array_keys(ListingFields::TRANSMISSIONS),
            'drivetrains' => array_keys(ListingFields::DRIVETRAINS),
            'body_types' => array_keys(ListingFields::BODIES),
            'euro_standards' => ListingFields::EUROS,
        ]);
    }

    private function validateListing(Request $request, bool $partial = false): array
    {
        Mileage::prepare($request);

        $rules = [
            'external_id' => ['nullable', 'string', 'max:100'],
            'brand_id' => ['exists:vehicle_brands,id'],
            'model_id' => ['exists:vehicle_models,id', ListingFields::modelRule((int) $request->input('brand_id'))],
            ...ListingFields::customNameRules($request),
            'car_variant' => ['nullable', 'string', 'max:120'],
            'ad_name' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['integer', 'min:0', 'max:4294967295'],
            'price_on_request' => ['boolean'],
            'currency' => ['in:EUR'],
            'year' => ['integer', 'min:1950'],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'fuel_type' => ListingFields::rule(ListingFields::FUELS),
            'engine_power_hp' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'transmission' => ListingFields::rule(ListingFields::TRANSMISSIONS),
            'drivetrain' => ListingFields::rule(ListingFields::DRIVETRAINS),
            'body_type' => ListingFields::rule(ListingFields::BODIES),
            'euro_standard' => ListingFields::rule(ListingFields::EUROS),
            'region_id' => ['nullable', 'exists:regions,id'],
            'city' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'string', Rule::in(LocationCatalog::abroadCountryCodes())],
            'feature_ids' => ['nullable', 'array'],
            'feature_ids.*' => ['exists:vehicle_features,id'],
        ];

        if (! $partial) {
            $rules['brand_id'][] = 'required';
            $rules['model_id'][] = 'required';
            $rules['car_variant'][] = 'nullable';
            $rules['price'][] = $request->boolean('price_on_request') ? 'nullable' : 'required';
            $rules['year'][] = 'required';
        }

        $data = $request->validate($rules, [
            ...ListingFields::customNameMessages(),
            'mileage.max' => __('messages.mileage_max'),
            'currency.in' => __('messages.currency_euro_only'),
            'price.max' => __('messages.price_max'),
            'engine_power_hp.max' => __('messages.engine_power_max'),
            'fuel_type.in' => __('messages.value_not_allowed'),
            'transmission.in' => __('messages.value_not_allowed'),
            'drivetrain.in' => __('messages.value_not_allowed'),
            'body_type.in' => __('messages.value_not_allowed'),
            'euro_standard.in' => __('messages.value_not_allowed'),
        ]);

        $data = ListingFields::keepCustomNames($data);

        if ($request->boolean('price_on_request')) {
            $data['price'] = 0;
        }

        if (! empty($data['country_code'])) {
            $data['country_code'] = strtoupper($data['country_code']);
            $data['region_id'] = null;
            $data['city'] = null;
        } else {
            $data['country_code'] = null;
        }

        if (array_key_exists('description', $data)) {
            $data['description'] = HtmlToPlainText::sanitize($data['description']);
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    private function assertModelBrand(array $data, ?Listing $listing = null): void
    {
        if (! isset($data['model_id'])) {
            return;
        }

        $brandId = (int) ($data['brand_id'] ?? $listing?->brand_id ?? 0);

        if ($brandId > 0 && ! ListingFields::modelMatchesBrand((int) $data['model_id'], $brandId)) {
            throw ValidationException::withMessages([
                'model_id' => __('messages.model_brand_mismatch'),
            ]);
        }
    }

    private function syncRelations(Listing $listing, array $data): void
    {
        if (array_key_exists('feature_ids', $data)) {
            $listing->features()->sync($data['feature_ids'] ?? []);
        }
    }

    private function findCompanyListing(int $companyId, string $id): Listing
    {
        return Listing::query()
            ->where('company_id', $companyId)
            ->where(function ($q) use ($id) {
                $q->where('id', $id)
                    ->orWhere('external_id', $id)
                    ->orWhere('ad_number', is_numeric($id) ? (int) $id : -1);
            })
            ->firstOrFail();
    }

    private function dailyListingLimitExceeded(int $companyId): bool
    {
        $limit = config('api.listings_per_day', 200);
        $count = Listing::query()
            ->where('company_id', $companyId)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        return $count >= $limit;
    }
}
