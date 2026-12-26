@php
    use App\Support\AdFacts;
    use App\Support\LocationCatalog;
    use App\Support\RichText;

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
    $stepFields = [
        0 => ['brand_id', 'model_id', 'custom_brand', 'custom_model', 'car_variant', 'title', 'year', 'mileage', 'confirm_mileage', 'images', 'photo_order', 'remove_images', 'description', 'video_url', 'vr_url'],
        1 => ['price', 'confirm_price', 'pricing_type', 'currency', 'location_type', 'region_id', 'city', 'country_code'],
        2 => ['fuel_type', 'engine_power_hp', 'engine_displacement_cc', 'transmission', 'drivetrain', 'body_type', 'color_exterior', 'color_interior', 'doors', 'seats', 'euro_standard', 'registration_type', 'vin', 'condition', 'warranty_until', 'first_registration_date', 'wltp_consumption', 'battery_capacity_kwh'],
        3 => ['features'],
    ];
    $initialStep = 0;

    if ($errors->any()) {
        foreach ($errors->keys() as $key) {
            $base = explode('.', $key)[0];

            foreach ($stepFields as $stepIndex => $fields) {
                if (in_array($base, $fields, true)) {
                    $initialStep = $stepIndex;
                    break 2;
                }
            }
        }
    }

    $needs = fn (string $field) => AdFacts::required($listing, $field);
    $photoRequired = AdFacts::photoRequired($listing);
    // A saved value was already accepted. Changing it asks again.
    $confirmed = fn (string $field) => $errors->any() ? (bool) old($field) : $listing->exists;

    $wizard = [
        'initialStep' => $initialStep,
        'existing' => $listing->exists && ! $errors->any(),
        'labels' => [
            __('messages.form_step_general'),
            __('messages.form_step_price'),
            __('messages.form_step_specs'),
            __('messages.form_step_features'),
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
>
    @csrf
    @if($listing->exists) @method('PUT') @endif
    <input type="hidden" name="currency" value="EUR">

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
                <span class="listing-wizard-label">{{ $label }}</span>
            </button>
        @endforeach
    </div>

    <div data-step="0" x-show="step === 0" x-cloak class="space-y-4">
    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.form_section_general') }}</h2>
        <div class="mt-4 space-y-4">
            <div x-data="listingBrandModel(@js(old('brand_id', $listing->brand_id)), @js(old('model_id', $listing->model_id)), @js($brands->firstWhere('is_other', true)?->id))" x-init="init()">
                <div class="grid gap-4 sm:grid-cols-2">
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
            <div>
                <label class="label">{{ __('messages.car_variant') }}</label>
                <input type="text" name="car_variant" class="input" value="{{ old('car_variant', $listing->car_variant) }}" placeholder="{{ __('messages.car_variant_hint') }}">
                <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.car_variant_help') }}</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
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
                    <label class="label">{{ __('messages.mileage') }}@if($needs('mileage')) *@endif</label>
                    <input type="number" name="mileage" x-model="mileage" @input="confirmed = false" @required($needs('mileage')) class="input" min="0" max="9999999" step="1" inputmode="numeric" value="{{ old('mileage', $listing->mileage) }}">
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
        <div x-data="listingPhotos(@js($existingImages))">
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
        <h2 class="section-title">{{ __('messages.form_section_description') }}</h2>
        <div class="mt-4 space-y-4">
            <div
                class="description-editor"
                data-skip-validation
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
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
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
    </section>
    </div>

    <div data-step="1" x-show="step === 1" x-cloak>
    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.form_section_price') }}</h2>
        <div class="mt-4 space-y-4" x-data="{ pricingType: @js($pricingType), price: @js((string) $priceInput), confirmed: @js($confirmed('confirm_price')) }">
            <div>
                <label class="label">{{ __('messages.pricing_type') }}</label>
                <select name="pricing_type" class="input sm:w-72" x-model="pricingType">
                    <option value="fixed" @selected($pricingType === 'fixed')>{{ __('messages.pricing_priced') }}</option>
                    <option value="negotiable" @selected($pricingType === 'negotiable')>{{ __('messages.pricing_negotiable') }}</option>
                    <option value="auction" @selected($pricingType === 'auction')>{{ __('messages.pricing_auction') }}</option>
                </select>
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
            <div x-data="{ locationType: @js($formLocationType) }">
                <label class="label">{{ __('messages.location') }} *</label>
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
        </div>
    </section>
    </div>

    <div data-step="2" x-show="step === 2" x-cloak>
    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.form_section_specs') }}</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                <label class="label">{{ __('messages.transmission') }}@if($needs('transmission')) *@endif</label>
                <select name="transmission" class="input" @required($needs('transmission'))>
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
                <label class="label">{{ __('messages.body_type') }}</label>
                <select name="body_type" class="input">
                    <option value="">—</option>
                    @foreach(\App\Support\ListingFields::BODIES as $value => $labelKey)
                        <option value="{{ $value }}" @selected(old('body_type', $listing->body_type) === $value)>{{ __('messages.'.$labelKey) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">{{ __('messages.condition') }}</label>
                <select name="condition" class="input">
                    <option value="used" @selected(old('condition', $listing->condition ?? 'used') === 'used')>{{ __('messages.condition_used') }}</option>
                    <option value="new" @selected(old('condition', $listing->condition) === 'new')>{{ __('messages.condition_new') }}</option>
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
            <div>
                <label class="label">{{ __('messages.color') }}</label>
                <input type="text" name="color_exterior" class="input" value="{{ old('color_exterior', $listing->color_exterior) }}">
            </div>
            <div>
                <label class="label">{{ __('messages.interior') }}</label>
                <input type="text" name="color_interior" class="input" value="{{ old('color_interior', $listing->color_interior) }}">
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
                <label class="label">{{ __('messages.vin') }}</label>
                <input type="text" name="vin" class="input" maxlength="17" value="{{ old('vin', $listing->vin) }}">
                <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.vin_help') }}</p>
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
    </section>
    </div>

    <div data-step="3" x-show="step === 3" x-cloak>
    <section class="card p-4 sm:p-5">
        <h2 class="section-title">{{ __('messages.features') }}</h2>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.form_features_help') }}</p>
        <div class="mt-4 space-y-4">
            @foreach($featureCategories as $category)
                <div class="feature-group">
                    <h3 class="feature-group-title">{{ $category->name }}</h3>
                    <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($category->features as $feature)
                            <label class="feature-option">
                                <input type="checkbox" name="features[]" value="{{ $feature->id }}"                                        @checked(in_array($feature->id, $selectedFeatures))>
                                <span>{{ $feature->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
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
