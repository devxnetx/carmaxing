@php
    use App\Services\AdFormHelp;
    use App\Services\PartsForSale;
    use App\Support\AdFacts;
    use App\Support\CarColors;
    use App\Support\CarParts;
    use App\Support\LocationCatalog;
    use App\Support\RichText;
    use App\Support\VehicleFeatures;

    $selectedFeatures = old('features', $listing->exists ? $listing->features->pluck('id')->toArray() : []);
    $formCountryCode = old('country_code', $listing->country_code);
    $formLocationType = old('location_type', LocationCatalog::isBulgaria($formCountryCode) ? 'bg' : 'abroad');
    $formAction = $formAction ?? ($listing->exists ? route('listings.update', $listing) : route('listings.store'));
    $cancelUrl = $cancelUrl ?? route('dashboard');
    $submitLabel = $submitLabel ?? ($listing->exists ? __('messages.save') : __('messages.publish_listing'));
    $pricingType = old('pricing_type');
    if (! in_array($pricingType, ['fixed', 'negotiable', 'auction'], true)) {
        $pricingType = $listing->exists ? $listing->displayPricingType() : 'fixed';
    }
    $priceInput = old('price');
    if ($priceInput === null) {
        if (! $listing->exists || $pricingType === 'negotiable') {
            $priceInput = '';
        } elseif ($pricingType === 'auction') {
            $priceInput = $listing->auction_start_price ?: $listing->price;
        } else {
            $priceInput = $listing->price_on_request ? '' : $listing->price;
        }
    }
    $canSellParts = PartsForSale::allowed(auth()->user(), $listing);
    $forParts = $canSellParts && (bool) old('for_parts', $listing->for_parts);
    $partGroups = $canSellParts ? CarParts::options() : [];
    $savedParts = $listing->for_parts ? $listing->parts->keyBy('part') : null;
    $partStates = [];

    // A car starts with everything. The seller only removes what is missing.
    foreach ($canSellParts ? CarParts::codes() : [] as $code) {
        $saved = $savedParts?->get($code);
        $partStates[$code] = [
            'state' => (string) old("parts.$code.state", $savedParts === null ? 'available' : ($saved === null ? 'missing' : ($saved->isSold() ? 'sold' : 'available'))),
            'price' => (string) old("parts.$code.price", $saved?->price),
        ];
    }

    $yearMax = (int) date('Y') + 1;
    $selectedYear = old('year', $listing->year);
    $selectedModelId = old('model_id', $listing->model_id);
    $selectedModelLabel = null;

    if ($selectedModelId) {
        $selectedModelLabel = (string) $listing->model_id === (string) $selectedModelId
            ? ($listing->model?->name ?? (string) $selectedModelId)
            : (string) $selectedModelId;
    }

    $selectedRegionId = (string) old('region_id', $listing->region_id);
    $selectedCityName = (string) old('city', $listing->city ?? '');
    $selectedCityValue = ($selectedRegionId !== '' && $selectedCityName !== '')
        ? $selectedRegionId.'::'.$selectedCityName
        : '';
    $cityGroups = [];
    $knownCityValues = [];

    foreach ($regions as $region) {
        $options = [];

        foreach (LocationCatalog::citiesForRegion($region) as $cityName) {
            $value = $region->id.'::'.$cityName;
            $options[] = ['value' => $value, 'label' => $cityName];
            $knownCityValues[$value] = true;
        }

        if ($options !== []) {
            $cityGroups[] = ['name' => $region->name, 'options' => $options];
        }
    }

    $extraCityOption = ($selectedCityValue !== '' && ! isset($knownCityValues[$selectedCityValue]))
        ? ['value' => $selectedCityValue, 'label' => $selectedCityName]
        : null;
    $selectedCountry = old('country_code', LocationCatalog::isBulgaria($listing->country_code) ? null : $listing->country_code);
    $descriptionInitial = RichText::sanitize(old('description', $listing->description)) ?? '';
    $vinWarning = session('vin_match') ?: (isset($vinMatch) ? $vinMatch : null);
    $existingImages = $listing->exists
        ? $listing->images->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()->map(fn ($image) => [
            'id' => $image->id,
            'url' => $image->url('medium'),
            'original_url' => $image->path_original ? route('listings.photos.original', [$listing, $image]) : null,
        ])->all()
        : [];
    $moreFields = ['doors', 'seats', 'euro_standard', 'registration_type', 'condition', 'warranty_until', 'first_registration_date', 'wltp_consumption', 'battery_capacity_kwh', 'color_interior'];
    $stepFields = [
        0 => ['for_parts', 'vin', 'modification_id', 'brand_id', 'model_id', 'custom_brand', 'custom_model', 'year', 'mileage', 'confirm_mileage', 'fuel_type', 'transmission', 'body_type', 'drivetrain', 'engine_power_hp', 'engine_displacement_cc'],
        1 => ['images', 'photo_order', 'remove_images', 'color_exterior', 'video_url', 'vr_url'],
        2 => ['parts', 'features', ...$moreFields],
        3 => ['price', 'confirm_price', 'pricing_type', 'currency', 'location_type', 'region_id', 'city', 'country_code', 'description', 'car_variant', 'title'],
    ];
    $moreDetailsOpen = $errors->hasAny($moreFields);
    $colors = CarColors::options();
    $popularFeatures = VehicleFeatures::popular($featureCategories);
    // Only a new ad is kept in the browser. Each profile has its own.
    $draftKey = $listing->exists ? null : AdFormHelp::draftKey(auth()->user());
    // A second ad with the same VIN is confirmed at the top and published from the last step.
    $initialStep = session('vin_match') ? 3 : 0;

    if ($errors->any()) {
        $failed = array_map(fn (string $key) => explode('.', $key)[0], $errors->keys());

        // The first step that needs something, whatever order the server checked in.
        foreach ($stepFields as $stepIndex => $fields) {
            if (array_intersect($failed, $fields) !== []) {
                $initialStep = $stepIndex;
                break;
            }
        }
    }

    $needs = fn (string $field) => AdFacts::required($listing, $field);
    // The same, but for a car for parts only what a buyer of parts needs.
    $neededNow = fn (string $field) => AdFacts::required($listing, $field, $forParts);
    $photoRequired = AdFacts::photoRequired($listing);
    // A saved value was already accepted. Changing it asks again.
    $confirmed = fn (string $field) => $errors->any() ? (bool) old($field) : $listing->exists;

    $wizard = [
        'initialStep' => $initialStep,
        'existing' => $listing->exists && ! $errors->any(),
        'draftKey' => $draftKey,
        'forParts' => $forParts,
        'partsLabel' => __('messages.form_step_parts'),
        'partsMessage' => __('messages.parts_none'),
        'startOverQuestion' => __('messages.form_draft_start_over_question'),
        // After a refused form the fields come back from the server, so only the photos are missing.
        'returned' => $errors->any() || session()->hasOldInput(),
        'vin' => [
            'url' => route('listings.vin'),
            'texts' => __('messages.form_vin_answers'),
        ],
        'similarPrice' => [
            'url' => route('listings.similar-price'),
            'text' => __('messages.form_similar_price'),
            'except' => $listing->id,
        ],
        'labels' => [
            __('messages.form_step_general'),
            __('messages.form_step_photos'),
            __('messages.form_step_features'),
            __('messages.form_step_price'),
        ],
        'errors' => collect($errors->getMessages())
            ->mapWithKeys(fn (array $messages, string $key) => [explode('.', $key)[0] => $messages[0]])
            ->except('images')
            ->all(),
        'good' => [
            'photos' => AdFacts::GOOD_PHOTO_COUNT,
            'description' => AdFacts::GOOD_DESCRIPTION_LENGTH,
            'vin' => AdFacts::VIN_LENGTH,
        ],
        'gapTexts' => [
            'photos' => __('messages.ad_gap_photos', ['good' => AdFacts::GOOD_PHOTO_COUNT]),
            'description' => __('messages.ad_gap_description'),
            'price' => __('messages.ad_gap_price'),
            'vin' => __('messages.ad_gap_vin'),
        ],
        'messages' => [
            'required' => __('messages.form_required'),
            'fill' => __('messages.form_fill'),
            'min' => __('messages.form_min'),
            'max' => __('messages.form_max'),
            'number' => __('messages.form_number'),
            'url' => __('messages.form_url'),
        ],
    ];
@endphp

@if($vinWarning)
    <div class="notice-warn mb-6">
        <p>{{ __('messages.vin_duplicate') }}</p>
        <a href="{{ $vinWarning['url'] }}" class="mt-1 inline-block text-brand-600 underline">{{ $vinWarning['title'] }}</a>
        <label class="mt-3 flex items-center gap-2">
            <input type="checkbox" name="confirm_duplicate_vin" value="1" form="listing-form" @checked(old('confirm_duplicate_vin'))>
            {{ __('messages.vin_duplicate_confirm') }}
        </label>
    </div>
@endif

@if($errors->any())
    <div class="notice-danger mb-6">
        <p class="font-medium">{{ __('messages.form_validation_summary') }}</p>
        <ul class="mt-2 list-inside list-disc space-y-1">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form
    id="listing-form"
    method="POST"
    action="{{ $formAction }}"
    enctype="multipart/form-data"
    novalidate
    class="listing-form space-y-4"
    x-data="listingFormWizard(@js($wizard))"
    @submit="submitForm($event)"
    @fill-fields="applyFields($event.detail)"
>
    @csrf
    @if($listing->exists) @method('PUT') @endif
    <input type="hidden" name="currency" value="EUR">

    <div class="notice-info flex flex-wrap items-center justify-between gap-3" x-show="restored" x-cloak role="status">
        <p>{{ __('messages.form_draft_restored') }}</p>
        <button type="button" class="btn-secondary" @click="startOver()">{{ __('messages.form_draft_start_over') }}</button>
    </div>

    <div class="listing-wizard" role="tablist" aria-label="{{ __('messages.new_listing') }}">
        @foreach($wizard['labels'] as $index => $label)
            <button
                type="button"
                role="tab"
                @click="go({{ $index }})"
                class="listing-wizard-tab"
                :class="{ 'is-on': step === {{ $index }}, 'is-done': done[{{ $index }}] }"
                :aria-selected="step === {{ $index }} ? 'true' : 'false'"
            >
                <span class="listing-wizard-number" x-text="done[{{ $index }}] ? '✓' : '{{ $index + 1 }}'">{{ $index + 1 }}</span>
                <span class="listing-wizard-label" @if($index === 2) x-text="forParts ? partsLabel : @js($label)" @endif>{{ $index === 2 && $forParts ? __('messages.form_step_parts') : $label }}</span>
            </button>
        @endforeach
    </div>

    <div data-step="0" x-show="step === 0" x-cloak class="space-y-4">
    @if($canSellParts)
        <section class="card p-4 sm:p-5">
            <span class="label" id="for-parts-label">{{ __('messages.form_what_to_sell') }}</span>
            <input type="hidden" name="for_parts" :value="forParts ? '1' : '0'" value="{{ $forParts ? 1 : 0 }}">
            <div class="segmented" role="group" aria-labelledby="for-parts-label">
                <button type="button" :class="{ 'is-on': !forParts }" :aria-pressed="!forParts" @click="sellAs(false)">{{ __('messages.form_whole_car') }}</button>
                <button type="button" :class="{ 'is-on': forParts }" :aria-pressed="forParts" @click="sellAs(true)">{{ __('messages.search_scope_parts') }}</button>
            </div>
            <p class="mt-2 text-[0.8125rem] text-[var(--color-text-muted)]" x-show="forParts" @if(! $forParts) x-cloak @endif>{{ __('messages.form_for_parts_help') }}</p>
        </section>
    @endif
    <section class="card p-4 sm:p-5">
        <label class="label" for="ad-vin">{{ __('messages.form_vin_label') }}</label>
        <div class="flex gap-2">
            <input type="text" id="ad-vin" name="vin" class="input min-w-0 flex-1 uppercase" maxlength="17" autocomplete="off" autocapitalize="characters" spellcheck="false" value="{{ old('vin', $listing->vin) }}" @input="vinNote = ''" @keydown.enter.prevent="readVin()">
            <button type="button" class="btn-secondary shrink-0" @click="readVin()" :disabled="vinBusy" :aria-busy="vinBusy">{{ __('messages.form_vin_fill') }}</button>
        </div>
        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.form_vin_help') }}</p>
        <p class="mt-3" :class="vinFilled ? 'notice-good' : 'notice-info'" x-show="vinNote" x-cloak x-text="vinNote" role="status"></p>
    </section>

    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.form_section_general') }}</h2>
        <div class="mt-4 space-y-4">
            <div x-data="listingBrandModel(@js(old('brand_id', $listing->brand_id)), @js(old('model_id', $listing->model_id)), @js($brands->firstWhere('is_other', true)?->id))" @ad-draft.window="restoreDraft($event.detail.fields)" x-init="init()">
                <div class="grid gap-4 min-[420px]:grid-cols-2">
                    <div>
                        <label class="label">{{ __('messages.brand') }} *</label>
                        <select
                            name="brand_id"
                            class="input"
                            required
                            x-model="brandId"
                            @change="loadModels($event.target.value)"
                        >
                            <option value="">{{ __('messages.choose_brand') }}</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}" @selected((string) old('brand_id', $listing->brand_id) === (string) $brand->id)>{{ $brand->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">{{ __('messages.model') }} *</label>
                        <select
                            name="model_id"
                            class="input"
                            required
                            x-model="modelId"
                            :disabled="loading || !brandId"
                        >
                            <option value="">{{ __('messages.choose_model') }}</option>
                            @if($selectedModelLabel)
                                <option value="{{ $selectedModelId }}" selected>{{ $selectedModelLabel }}</option>
                            @endif
                            <template x-for="s in series" :key="'s'+s.id">
                                <optgroup :label="s.name">
                                    <template x-for="c in s.children" :key="c.id">
                                        <option :value="String(c.id)" x-text="c.name"></option>
                                    </template>
                                </optgroup>
                            </template>
                            <template x-for="m in flatModels" :key="'m'+m.id">
                                <option :value="String(m.id)" x-text="m.name"></option>
                            </template>
                        </select>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]" x-show="loading" x-cloak>{{ __('messages.loading_models') }}</p>
                    </div>
                    <x-custom-vehicle-name :brand="old('custom_brand', $listing->custom_brand)" :model="old('custom_model', $listing->custom_model)" />
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="label">{{ __('messages.year') }} *</label>
                    <select name="year" class="input" required>
                        <option value="">{{ __('messages.date_year') }}</option>
                        @for($year = $yearMax; $year >= 1950; $year--)
                            <option value="{{ $year }}" @selected((string) $selectedYear === (string) $year)>{{ $year }}</option>
                        @endfor
                    </select>
                </div>
                <div x-data="{ mileage: @js((string) old('mileage', $listing->mileage)), confirmed: @js($confirmed('confirm_mileage')) }">
                    <label class="label">{{ __('messages.mileage') }}@if($needs('mileage'))<span x-show="!forParts"> *</span>@endif</label>
                    <input type="number" name="mileage" x-model="mileage" @input="confirmed = false" @required($neededNow('mileage')) @if($needs('mileage')) :required="!forParts" @endif class="input" min="0" max="9999999" step="1" inputmode="numeric" value="{{ old('mileage', $listing->mileage) }}">
                    <template x-if="Number(mileage) > @js(AdFacts::HIGHEST_USUAL_MILEAGE) && Number(mileage) <= 9999999">
                        <label class="unlikely-value">
                            <input type="checkbox" name="confirm_mileage" value="1" x-model="confirmed" required>
                            <span x-text="@js(__('messages.confirm_mileage')).replace(':value', Number(mileage).toLocaleString('en-US'))"></span>
                        </label>
                    </template>
                </div>
            </div>
        </div>
    </section>

    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.form_section_specs') }}</h2>
        <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
            <div>
                <label class="label">{{ __('messages.fuel_type') }}@if($needs('fuel_type')) *@endif</label>
                <select name="fuel_type" class="input" @required($needs('fuel_type'))>
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::FUELS as $value => $labelKey)
                        <option value="{{ $value }}" @selected(old('fuel_type', $listing->fuel_type) === $value)>{{ __('messages.'.$labelKey) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.body_type') }}</label>
                <select name="body_type" class="input">
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::BODIES as $value => $labelKey)
                        <option value="{{ $value }}" @selected(old('body_type', $listing->body_type) === $value)>{{ __('messages.'.$labelKey) }}</option>
                    @endforeach
                </select>
            </div>
            <div
                class="col-span-full"
                x-data="modificationPicker(@js(route('listings.modifications')), @js((string) old('modification_id', $listing->modification_id)))"
                @ad-draft.window="restoreDraft($event.detail.fields.modification_id)"
                x-show="groups.length"
                x-cloak
            >
                <label class="label" for="ad-modification">{{ __('messages.modification') }}</label>
                <input type="hidden" name="modification_id" :value="picked" value="{{ old('modification_id', $listing->modification_id) }}">
                <select id="ad-modification" class="input" x-model="picked" @change="$nextTick(() => fill())">
                    <option value="">{{ __('messages.modification_unknown') }}</option>
                    <template x-for="(group, index) in groups" :key="index">
                        <optgroup :label="group.title || @js(__('messages.modification'))">
                            <template x-for="item in group.items" :key="item.id">
                                <option :value="String(item.id)" x-text="item.name" :selected="String(item.id) === picked"></option>
                            </template>
                        </optgroup>
                    </template>
                </select>
                <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.modification_help') }}</p>
            </div>
            <div>
                <label class="label">{{ __('messages.transmission') }}@if($needs('transmission'))<span x-show="!forParts"> *</span>@endif</label>
                <select name="transmission" class="input" @required($neededNow('transmission')) @if($needs('transmission')) :required="!forParts" @endif>
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::TRANSMISSIONS as $value => $labelKey)
                        <option value="{{ $value }}" @selected(old('transmission', $listing->transmission) === $value)>{{ __('messages.'.$labelKey) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.drivetrain') }}</label>
                <select name="drivetrain" class="input">
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::DRIVETRAINS as $value => $labelKey)
                        <option value="{{ $value }}" @selected(old('drivetrain', $listing->drivetrain) === $value)>{{ __('messages.'.$labelKey) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.power') }} ({{ __('messages.hp') }})</label>
                <input type="number" name="engine_power_hp" class="input" min="0" value="{{ old('engine_power_hp', $listing->engine_power_hp) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.displacement') }} ({{ __('messages.cc') }})</label>
                <input type="number" name="engine_displacement_cc" class="input" min="0" value="{{ old('engine_displacement_cc', $listing->engine_displacement_cc) }}">
            </div>
        </div>
    </section>
    </div>

    <div data-step="1" x-show="step === 1" x-cloak class="space-y-4">
    <section class="card p-4 sm:p-5">
        <div x-data="listingPhotos(@js($existingImages))" @ad-draft.window="restoreDraft($event.detail.photos)">
            <h2 class="section-title">{{ __('messages.form_section_photos') }}@if($photoRequired) *@endif</h2>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.form_photos_help') }}</p>
            <input type="hidden" name="photo_order_submitted" value="1">
            <input type="hidden" name="photos_cleared" value="0" :value="items.length === 0 ? '1' : '0'">

            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3" x-show="items.length" x-cloak>
                <template x-for="(item, index) in items" :key="item.kind + '-' + (item.id || item.url) + '-' + index">
                    <div class="overflow-hidden rounded-lg border border-[var(--color-border)]">
                        <div class="relative">
                            <img :src="item.url" :alt="item.name || ''" class="aspect-[4/3] w-full object-cover">
                            <span x-show="index === 0" class="absolute left-2 top-2 rounded bg-[var(--color-good-soft)] px-2 py-0.5 text-[0.8125rem] font-bold text-[var(--color-good)]">{{ __('messages.photo_cover') }}</span>
                        </div>
                        <div class="flex gap-1 p-2">
                            <button type="button" class="btn-secondary photo-button" @click="move(index, -1)" :disabled="index === 0" aria-label="{{ __('messages.photo_move_earlier') }}" title="{{ __('messages.photo_move_earlier') }}"><x-icon name="chevron-left" class="h-4 w-4 sm:hidden" /><span class="hidden sm:inline">{{ __('messages.photo_move_earlier') }}</span></button>
                            <button type="button" class="btn-secondary photo-button" @click="move(index, 1)" :disabled="index === items.length - 1" aria-label="{{ __('messages.photo_move_later') }}" title="{{ __('messages.photo_move_later') }}"><x-icon name="chevron-right" class="h-4 w-4 sm:hidden" /><span class="hidden sm:inline">{{ __('messages.photo_move_later') }}</span></button>
                            <button type="button" class="btn-danger photo-button" @click="remove(index)" aria-label="{{ __('messages.remove_photo') }}" title="{{ __('messages.remove_photo') }}"><x-icon name="x" class="h-4 w-4 sm:hidden" /><span class="hidden sm:inline">{{ __('messages.remove_photo') }}</span></button>
                        </div>
                        <a x-show="item.original_url" :href="item.original_url" class="block px-2 pb-2 text-[0.8125rem] text-brand-600 underline">{{ __('messages.download_original') }}</a>
                        <input type="hidden" name="photo_order[]" :value="token(item)">
                    </div>
                </template>
            </div>

            {{-- Which photos to take. Each tile opens the same picker. --}}
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4" x-show="items.length === 0">
                @foreach(['front', 'back', 'interior', 'dashboard'] as $angle)
                    <button type="button" class="photo-hint" @click="$refs.files.click()">
                        <x-icon name="plus" class="h-5 w-5" /><span>{{ __('messages.photo_angles.'.$angle) }}</span>
                    </button>
                @endforeach
            </div>
            <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.form_photos_tip', ['good' => AdFacts::GOOD_PHOTO_COUNT]) }}</p>

            <div class="mt-4">
                <button type="button" class="btn-secondary" data-gap="photos" @click="$refs.files.click()" :disabled="items.length >= 20">{{ __('messages.add_photos') }}</button>
                <input
                    type="file"
                    name="images[]"
                    x-ref="files"
                    class="sr-only"
                    accept="image/jpeg,image/png,image/webp,image/heic,image/heif,.jpg,.jpeg,.png,.webp,.heic,.heif"
                    multiple
                    @if($photoRequired) :required="items.length === 0" @endif
                    @change="addFiles($event)"
                >
                @error('images')<p class="field-error" data-field-error>{{ $message }}</p>@enderror
                @error('images.*')<p class="field-error" data-field-error>{{ $message }}</p>@enderror
            </div>
        </div>
    </section>

    <section class="card p-4 sm:p-5">
            <div x-data="colorPicker(@js(old('color_exterior', $listing->color_exterior)), @js(array_column($colors, 'value')))" @ad-draft.window="restoreDraft($event.detail.fields.color_exterior)">
                <span class="label" id="color_exterior-label">{{ __('messages.color') }}</span>
                <input type="hidden" name="color_exterior" :value="value" value="{{ old('color_exterior', $listing->color_exterior) }}">
                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="color_exterior-label">
                    @foreach($colors as $color)
                        <button type="button" class="choice-chip" :class="{ 'is-on': !other && value === @js($color['value']) }" :aria-pressed="!other && value === @js($color['value'])" @click="pick(@js($color['value']))">
                            <span class="color-dot" style="background-color: {{ $color['swatch'] }}"></span>{{ $color['label'] }}
                        </button>
                    @endforeach
                    <button type="button" class="choice-chip" :class="{ 'is-on': other }" :aria-pressed="other" @click="pickOther()">{{ __('messages.color_other') }}</button>
                </div>
                <input type="text" x-show="other" x-cloak x-ref="typed" x-model="value" maxlength="50" class="input mt-2 sm:w-72" aria-label="{{ __('messages.color_other_name') }}" placeholder="{{ __('messages.color_other_name') }}">
            </div>
    </section>

    <details class="card form-more" @if(old('video_url', $listing->video_url) || old('vr_url', $listing->vr_url)) open @endif>
        <summary><span>{{ __('messages.form_section_media') }}</span><x-icon name="chevron-right" class="form-more-arrow h-5 w-5" /></summary>
        <div class="form-more-body">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">{{ __('messages.video_url') }}</label>
                    <input type="url" name="video_url" class="input" value="{{ old('video_url', $listing->video_url) }}" placeholder="https://www.youtube.com/watch?v=">
                </div>
                <div>
                    <label class="label">{{ __('messages.vr_url') }}</label>
                    <input type="url" name="vr_url" class="input" value="{{ old('vr_url', $listing->vr_url) }}" placeholder="https://">
                </div>
            </div>
        </div>
    </details>
    </div>

    <div data-step="2" x-show="step === 2" x-cloak class="space-y-4">
    @if($canSellParts)
    <section class="card p-4 sm:p-5" x-show="forParts" x-cloak x-data="partsPicker(@js($partStates))" @ad-draft.window="restoreDraft($event.detail.fields)">
        <h2 class="section-title">{{ __('messages.form_step_parts') }}</h2>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]"><strong class="text-[var(--color-text)]">{{ __('messages.form_parts_all_on') }}</strong> {{ __('messages.form_parts_help') }}</p>
        {{-- Switched off for a whole car, so that nothing about parts is sent. --}}
        <fieldset :disabled="!forParts" @disabled(! $forParts)>
            @foreach($partGroups as $group)
                @php $codes = array_column($group['parts'], 'code'); @endphp
                <div class="mt-5 flex items-center justify-between gap-3">
                    <h3 class="text-sm font-bold">{{ $group['name'] }}</h3>
                    <button type="button" class="link-action" @click="toggleGroup(@js($codes))" x-text="anyOn(@js($codes)) ? @js(__('messages.form_parts_remove_group')) : @js(__('messages.form_parts_add_group'))"></button>
                </div>
                <div class="part-tiles mt-2">
                    @foreach($group['parts'] as $part)
                        <div class="part-tile" :class="{ 'is-on': isOn('{{ $part['code'] }}'), 'is-sold': isSold('{{ $part['code'] }}') }">
                            <input type="hidden" name="parts[{{ $part['code'] }}][state]" :value="items.{{ $part['code'] }}.state" value="{{ $partStates[$part['code']]['state'] }}">
                            <button type="button" class="part-tile-main" @click="toggle('{{ $part['code'] }}')" :aria-pressed="isOn('{{ $part['code'] }}')">
                                <x-part-icon :name="$part['icon']" class="h-6 w-6 shrink-0" />
                                <span class="part-tile-name">{{ $part['name'] }}</span>
                                <x-icon name="check" class="part-tile-check h-4 w-4" />
                            </button>
                            <div class="part-tile-price">
                                <input
                                    type="number"
                                    name="parts[{{ $part['code'] }}][price]"
                                    x-model="items.{{ $part['code'] }}.price"
                                    x-show="isOn('{{ $part['code'] }}')"
                                    :disabled="!isOn('{{ $part['code'] }}')"
                                    min="1"
                                    max="{{ CarParts::HIGHEST_PRICE }}"
                                    step="1"
                                    inputmode="numeric"
                                    placeholder="{{ __('messages.pricing_negotiable') }}"
                                    aria-label="{{ $part['name'] }}: {{ __('messages.price') }} (EUR)"
                                >
                                <span x-show="!isOn('{{ $part['code'] }}')" x-text="isSold('{{ $part['code'] }}') ? @js(__('messages.part_sold')) : @js(__('messages.part_missing'))"></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </fieldset>
        <p class="field-error mt-4" data-parts-error x-show="partsError" x-cloak x-text="partsError" role="alert"></p>
    </section>
    @endif
    <section class="card p-4 sm:p-5" x-show="!forParts" x-data="featurePicker(@js(array_map('strval', $selectedFeatures)))" @ad-draft.window="restoreDraft($event.detail.fields['features[]'])">
        <h2 class="section-title">{{ __('messages.features') }}</h2>
        <h3 class="mt-4 mb-2 text-sm font-bold" id="popular-features">{{ __('messages.form_features_popular') }}</h3>
        <div class="flex flex-wrap gap-2" role="group" aria-labelledby="popular-features">
            @foreach($popularFeatures as $feature)
                <button type="button" class="choice-chip" :class="{ 'is-on': has({{ $feature->id }}) }" :aria-pressed="has({{ $feature->id }})" @click="toggle({{ $feature->id }})">{{ $feature->name }}</button>
            @endforeach
        </div>

        <h3 class="mt-6 mb-2 text-sm font-bold">{{ __('messages.form_features_all') }}</h3>
        <input type="search" x-model="query" @keydown.enter.prevent class="input" placeholder="{{ __('messages.form_features_search') }}" aria-label="{{ __('messages.form_features_search') }}">
        <div class="mt-3 space-y-2">
            @foreach($featureCategories as $category)
                <details class="form-more feature-block" x-data="{ ids: @js($category->features->pluck('id')->map(fn ($id) => (string) $id)->all()), names: @js($category->features->map(fn ($feature) => mb_strtolower($feature->name))->all()) }" x-show="anyMatch(names)" x-effect="follow($el, names)">
                    <summary><span>{{ $category->name }}</span><span class="feature-count" x-show="count(ids)" x-text="count(ids)" x-cloak></span><x-icon name="chevron-right" class="form-more-arrow h-5 w-5" /></summary>
                    <div class="form-more-body grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($category->features as $feature)
                            <label class="feature-option" x-show="matches(@js(mb_strtolower($feature->name)))">
                                <input type="checkbox" name="features[]" value="{{ $feature->id }}" x-model="picked" @checked(in_array($feature->id, $selectedFeatures))>
                                <span>{{ $feature->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </details>
            @endforeach
            <p class="text-sm text-[var(--color-text-muted)]" x-show="nothingFound" x-cloak>{{ __('messages.form_features_none') }}</p>
        </div>
    </section>

    <details class="card form-more" @if($moreDetailsOpen) open @endif>
        <summary><span>{{ __('messages.form_more_details') }}<small>{{ __('messages.form_more_details_help') }}</small></span><x-icon name="chevron-right" class="form-more-arrow h-5 w-5" /></summary>
        <div class="form-more-body space-y-4">
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
            <div>
                <label class="label">{{ __('messages.condition') }}</label>
                <select name="condition" class="input">
                    <option value="used" @selected(old('condition', $listing->condition ?? 'used') === 'used')>{{ __('messages.condition_used') }}</option>
                    <option value="new" @selected(old('condition', $listing->condition) === 'new')>{{ __('messages.condition_new') }}</option>
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.doors') }}</label>
                <input type="number" name="doors" class="input" min="1" max="7" value="{{ old('doors', $listing->doors) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.seats') }}</label>
                <input type="number" name="seats" class="input" min="1" max="12" value="{{ old('seats', $listing->seats) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.euro_standard') }}</label>
                <select name="euro_standard" class="input">
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::EUROS as $euro)
                        <option value="{{ $euro }}" @selected(old('euro_standard', $listing->euro_standard) === $euro)>{{ strtoupper($euro) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.registration_type') }}</label>
                <select name="registration_type" class="input">
                    <option value="">—</option>
                    <option value="permanent" @selected(old('registration_type', $listing->registration_type) === 'permanent')>{{ __('messages.registration_permanent') }}</option>
                    <option value="temporary" @selected(old('registration_type', $listing->registration_type) === 'temporary')>{{ __('messages.registration_temporary') }}</option>
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.wltp_consumption') }}</label>
                <input type="number" step="0.1" name="wltp_consumption" class="input" value="{{ old('wltp_consumption', $listing->wltp_consumption) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.battery_capacity') }}</label>
                <input type="number" step="0.1" name="battery_capacity_kwh" class="input" value="{{ old('battery_capacity_kwh', $listing->battery_capacity_kwh) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.warranty') }}</label>
                <x-date-select name="warranty_until" :value="old('warranty_until', $listing->warranty_until)" />
            </div>
            <div>
                <label class="label">{{ __('messages.first_registration') }}</label>
                <x-date-select name="first_registration_date" :value="old('first_registration_date', $listing->first_registration_date)" />
            </div>
        </div>
            <div x-data="colorPicker(@js(old('color_interior', $listing->color_interior)), @js(array_column($colors, 'value')))" @ad-draft.window="restoreDraft($event.detail.fields.color_interior)">
                <span class="label" id="color_interior-label">{{ __('messages.color_interior') }}</span>
                <input type="hidden" name="color_interior" :value="value" value="{{ old('color_interior', $listing->color_interior) }}">
                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="color_interior-label">
                    @foreach($colors as $color)
                        <button type="button" class="choice-chip" :class="{ 'is-on': !other && value === @js($color['value']) }" :aria-pressed="!other && value === @js($color['value'])" @click="pick(@js($color['value']))">
                            <span class="color-dot" style="background-color: {{ $color['swatch'] }}"></span>{{ $color['label'] }}
                        </button>
                    @endforeach
                    <button type="button" class="choice-chip" :class="{ 'is-on': other }" :aria-pressed="other" @click="pickOther()">{{ __('messages.color_other') }}</button>
                </div>
                <input type="text" x-show="other" x-cloak x-ref="typed" x-model="value" maxlength="50" class="input mt-2 sm:w-72" aria-label="{{ __('messages.color_other_name') }}" placeholder="{{ __('messages.color_other_name') }}">
            </div>
        </div>
    </details>
    </div>

    <div data-step="3" x-show="step === 3" x-cloak class="space-y-4">
    <section class="card p-4 sm:p-5">
        <h2 class="section-title" x-text="forParts ? @js(__('messages.form_price_whole_car')) : @js(__('messages.form_step_price'))">{{ $forParts ? __('messages.form_price_whole_car') : __('messages.form_step_price') }}</h2>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]" x-show="forParts" @if(! $forParts) x-cloak @endif>{{ __('messages.form_price_whole_car_help') }}</p>
        <div class="mt-4 space-y-4" @sell-as.window="pricingType = $event.detail && !price ? 'negotiable' : (pricingType === 'negotiable' && !price ? 'fixed' : pricingType)" x-data="{ pricingType: @js($pricingType), price: @js((string) $priceInput), confirmed: @js($confirmed('confirm_price')) }">
            <div>
                <label class="label">{{ __('messages.pricing_type') }}</label>
                <div class="location-switch segmented price-switch" role="radiogroup" aria-label="{{ __('messages.pricing_type') }}">
                    @foreach(['fixed' => 'pricing_priced', 'negotiable' => 'pricing_negotiable', 'auction' => 'pricing_auction'] as $type => $labelKey)
                        <label @if($type === 'auction') x-show="!forParts" @endif>
                            <input type="radio" name="pricing_type" value="{{ $type }}" x-model="pricingType" @checked($pricingType === $type)>
                            <span>{{ __('messages.'.$labelKey) }}</span>
                        </label>
                    @endforeach
                </div>
                @unless($listing->exists && $listing->auctionCanRestart())
                <p class="mt-2 text-[0.8125rem] text-[var(--color-text-muted)]" x-show="pricingType === 'auction'" @if($pricingType !== 'auction') x-cloak @endif>{{ __('messages.auction_length_note') }}</p>
                @endunless
                @if($listing->exists && $listing->auctionCanRestart())
                    <p class="mt-2 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.auction_over_form') }}</p>
                @elseif($listing->exists && $listing->bids()->exists())
                    <p class="mt-2 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.auction_locked') }}</p>
                @endif
            </div>
            <div class="sm:w-56" x-show="pricingType !== 'negotiable'" @if($pricingType === 'negotiable') x-cloak @endif>
                <label class="label" x-text="pricingType === 'auction' ? @js(__('messages.auction_start_price')) : @js(__('messages.form_step_price'))">{{ $pricingType === 'auction' ? __('messages.auction_start_price') : __('messages.form_step_price') }}</label>
                <input
                    type="number"
                    name="price"
                    x-model="price"
                    @input="confirmed = false"
                    class="input"
                    min="1"
                    placeholder="EUR"
                    @disabled($pricingType === 'negotiable')
                    @required($pricingType !== 'negotiable')
                    :required="pricingType !== 'negotiable'"
                    :disabled="pricingType === 'negotiable'"
                    value="{{ $priceInput }}"
                    aria-label="{{ __('messages.form_step_price') }} (EUR)"
                >
                <template x-if="Number(price) > 0 && ((pricingType === 'fixed' && Number(price) < @js(AdFacts::LOWEST_USUAL_PRICE)) || (pricingType !== 'negotiable' && Number(price) > @js(AdFacts::HIGHEST_USUAL_PRICE)))">
                    <label class="unlikely-value">
                        <input type="checkbox" name="confirm_price" value="1" x-model="confirmed" required>
                        <span x-text="@js(__('messages.confirm_price')).replace(':value', Number(price).toLocaleString('en-US'))"></span>
                    </label>
                </template>
            </div>
            <p class="price-hint" x-show="similarPrice && pricingType === 'fixed' && !forParts" x-cloak x-text="similarPrice" role="status"></p>
        </div>
    </section>

    <section class="card p-4 sm:p-5">
            <div x-data="{ locationType: @js($formLocationType) }">
                <h2 class="section-title mb-3">{{ __('messages.location') }} *</h2>
                <div class="sm:w-80"><x-location-switch :location-type="$formLocationType" /></div>

                <div class="mt-3">
                    <div x-show="locationType === 'bg'" @if($formLocationType !== 'bg') x-cloak @endif>
                        <label class="label">{{ __('messages.city') }} *</label>
                        <select
                            name="city"
                            class="input"
                            @disabled($formLocationType !== 'bg')
                            @required($formLocationType === 'bg')
                            :disabled="locationType !== 'bg'"
                            :required="locationType === 'bg'"
                        >
                            <option value="">{{ __('messages.location_select_city') }}</option>
                            @if($extraCityOption)
                                <option value="{{ $extraCityOption['value'] }}" selected>{{ $extraCityOption['label'] }}</option>
                            @endif
                            @foreach($cityGroups as $group)
                                <optgroup label="{{ $group['name'] }}">
                                    @foreach($group['options'] as $cityOption)
                                        <option value="{{ $cityOption['value'] }}" @selected($cityOption['value'] === $selectedCityValue)>{{ $cityOption['label'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @if(($cityFromLastAd ?? false) && ! $wizard['returned'])
                            <p x-show="!cityPicked" class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.form_city_from_last_ad') }}</p>
                        @endif
                    </div>

                    <div x-show="locationType === 'abroad'" @if($formLocationType !== 'abroad') x-cloak @endif>
                        <label class="label">{{ __('messages.location_country') }} *</label>
                        <select
                            name="country_code"
                            class="input"
                            @disabled($formLocationType !== 'abroad')
                            @required($formLocationType === 'abroad')
                            :disabled="locationType !== 'abroad'"
                            :required="locationType === 'abroad'"
                        >
                            <option value="">{{ __('messages.location_country') }}</option>
                            @foreach($countries as $country)
                                <option value="{{ $country['code'] }}" @selected((string) $selectedCountry === (string) $country['code'])>{{ $country['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
    </section>

    <section class="card p-4 sm:p-5">
            <div
                class="description-editor"
                data-skip-validation
                @ad-draft.window="restoreDraft($event.detail.fields.description)"
                x-data="richTextEditor(@js($descriptionInitial), @js([
                    'bold' => __('messages.form_bold'),
                    'italic' => __('messages.form_italic'),
                    'underline' => __('messages.form_underline'),
                    'ordered' => __('messages.form_list_ordered'),
                    'bullet' => __('messages.form_list'),
                    'link' => __('messages.form_link'),
                    'clear' => __('messages.form_clear_format'),
                ]))"
            >
                <label class="label">{{ __('messages.description') }}</label>
                <p class="mb-2 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.form_description_help') }}</p>
                <div x-ref="editor"></div>
                <textarea x-ref="input" name="description" class="hidden">{{ $descriptionInitial }}</textarea>
            </div>
    </section>

    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.car_variant') }}</h2>
        <p class="mt-1 break-words text-lg font-bold" x-text="adName" aria-live="polite"></p>
        <label class="label mt-3" for="car-variant">{{ __('messages.car_variant_label') }}</label>
        <input type="text" id="car-variant" name="car_variant" class="input" maxlength="120" value="{{ old('car_variant', $listing->car_variant) }}" placeholder="{{ __('messages.car_variant_hint') }}">
        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.car_variant_help') }}</p>
    </section>
    </div>

    {{-- Advice for the seller only. Nothing here stops the ad from going out. --}}
    <section class="card p-4 sm:p-5" x-show="shownGaps.length" x-cloak aria-labelledby="ad-gaps-title">
        <h2 id="ad-gaps-title" class="text-[0.9375rem] font-bold">{{ __('messages.ad_gaps_title') }}</h2>
        <p class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.ad_gaps_help') }}</p>
        <ul class="mt-1">
            <template x-for="gap in shownGaps" :key="gap.name">
                <li>
                    <button type="button" class="flex min-h-[2.75rem] w-full items-center gap-2 text-left text-sm font-medium text-[var(--color-link)] hover:underline" @click="openGap(gap)">
                        <x-icon name="plus" class="h-4 w-4 shrink-0" /><span x-text="gap.text"></span>
                    </button>
                </li>
            </template>
        </ul>
    </section>

    <div class="listing-dock">
        <a href="{{ $cancelUrl }}" class="btn-secondary" x-show="step === 0">{{ __('messages.cancel') }}</a>
        <button type="button" class="btn-secondary" x-show="step > 0" x-cloak @click="back()">{{ __('messages.form_previous') }}</button>
        <button type="button" class="btn-primary" x-show="step < labels.length - 1" @click="next()">{{ __('messages.form_next') }}</button>
        <button type="submit" class="btn-primary" x-show="step === labels.length - 1" x-cloak>{{ $submitLabel }}</button>
    </div>
</form>
