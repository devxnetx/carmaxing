@props([
    'scope',
    'regions',
    'featureCategories',
    'brands',
    'brandCounts' => [],
    'regionCounts' => [],
    'countries' => [],
    'filters' => [],
    'extendedOpen' => false,
    'showScopeTabs' => true,
    'showExtendedToggle' => true,
    'scopeTabTarget' => 'form',
])

@php
    use App\Enums\SearchScope;
    use App\Services\SearchMakeFilter;

    $fuelTypes = SearchMakeFilter::fuelOptions();
    $transmissions = SearchMakeFilter::transmissionOptions();
    $currentYear = date('Y');
    $tenderPeriod = $filters['tender_period'] ?? '';
    $priceCurrency = $scope === SearchScope::Imports ? 'USD' : 'EUR';
    $make = ['picks' => [], 'summary' => ''];
    $picker = null;
    $placeSummary = '';
    $searchPricingType = (string) ($filters['pricing_type'] ?? '');
    if (! in_array($searchPricingType, ['negotiable', 'priced', 'auction'], true)) {
        $searchPricingType = '';
    }
    $locationType = ($filters['location_type'] ?? '') === 'abroad' ? 'abroad' : 'bg';
    $countryCode = $locationType === 'abroad' ? strtoupper((string) ($filters['country_code'] ?? '')) : '';

    if ($scope !== SearchScope::Auctions) {
        $make = SearchMakeFilter::present($filters);
        $regionModel = collect($regions)->firstWhere('id', (int) ($filters['region_id'] ?? 0));
        $placeSummary = collect([$regionModel?->name, $filters['city'] ?? null])->filter()->implode(', ');
        $picker = [
            'extended' => (bool) $extendedOpen,
            'full' => false,
            'scope' => $scope->value,
            'brands' => collect($brands)->map(fn ($brand) => [
                'id' => $brand->id,
                'name' => $brand->name,
                'popular' => (bool) $brand->is_popular,
                'count' => (int) ($brandCounts[$brand->id] ?? 0),
            ])->values()->all(),
            'regions' => collect($regions)->map(fn ($region) => [
                'id' => $region->id,
                'name' => $region->name,
                'count' => (int) ($regionCounts[$region->id] ?? 0),
            ])->values()->all(),
            'picks' => $make['picks'],
            'regionId' => $filters['region_id'] ?? '',
            'city' => $filters['city'] ?? '',
            'locationType' => $locationType,
            'countryCode' => $countryCode,
            'fuels' => array_values((array) ($filters['fuel_type'] ?? [])),
            'transmissions' => array_values((array) ($filters['transmission'] ?? [])),
            'fuelOptions' => collect($fuelTypes)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'transmissionOptions' => collect($transmissions)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'labels' => [
                'any' => __('messages.any'),
                'popular' => __('messages.popular_brands'),
                'allBrands' => __('messages.all_brands'),
                'allModels' => __('messages.all_models'),
                'allCities' => __('messages.all_cities'),
                'searchMake' => __('messages.search_make'),
                'searchModel' => __('messages.search_model'),
                'searchPlace' => __('messages.search_place'),
                'remove' => __('messages.remove_make'),
                'done' => __('messages.apply_filters'),
                'close' => __('messages.close'),
                'back' => __('messages.back'),
                'loading' => '...',
                'noModels' => __('messages.no_models_for_brand'),
                'brand' => __('messages.brand_and_model'),
                'county' => __('messages.location_region'),
                'city' => __('messages.location_subcity'),
                'fuel' => __('messages.fuel_type'),
                'transmission' => __('messages.transmission'),
            ],
        ];
    }
@endphp

<x-search-filter-runtime />

<form
    method="GET"
    action="{{ route($scope->resultsRouteName()) }}"
    @if($picker)
        x-data="catalogFilters(@js($picker))"
    @endif
    class="card p-5"
>
    @if($scope === SearchScope::Auctions)
        <div class="grid gap-6 sm:grid-cols-2">
            <div>
                <label class="label">{{ __('messages.tender_period') }}</label>
                <div class="filter-pills" role="radiogroup" aria-label="{{ __('messages.tender_period') }}">
                    <label class="filter-pill">
                        <input type="radio" name="tender_period" value="" @checked($tenderPeriod === '')>
                        <span>{{ __('messages.tender_period_active') }}</span>
                    </label>
                    <label class="filter-pill">
                        <input type="radio" name="tender_period" value="upcoming" @checked($tenderPeriod === 'upcoming')>
                        <span>{{ __('messages.tender_period_upcoming') }}</span>
                    </label>
                    <label class="filter-pill">
                        <input type="radio" name="tender_period" value="today" @checked($tenderPeriod === 'today')>
                        <span>{{ __('messages.tender_period_today') }}</span>
                    </label>
                    <label class="filter-pill">
                        <input type="radio" name="tender_period" value="past" @checked($tenderPeriod === 'past')>
                        <span>{{ __('messages.tender_period_past') }}</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="label">{{ __('messages.oblast') }}</label>
                <select name="region_id" class="input">
                    <option value="">{{ __('messages.any') }}</option>
                    @foreach($regions as $region)
                        <option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') == $region->id)>{{ $region->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    @else
        <div @class([
            'search-form-main-grid',
            'search-form-main-grid--two' => $scope === SearchScope::Imports,
        ])>
            <div class="search-make-field min-w-0">
                <label class="label">{{ __('messages.brand') }}</label>
                <button type="button" class="input search-picker-trigger" @click="openBrands()">
                    <span class="search-make-summary" x-text="brandSummary || labels.any">{{ $make['summary'] !== '' ? $make['summary'] : __('messages.any') }}</span>
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </button>

                @if($scope === SearchScope::Listings)
                    <div class="search-engine-pair">
                        <div>
                            <label class="label" for="search-fuel">{{ __('messages.fuel_type') }}</label>
                            <select id="search-fuel" name="fuel_type[]" class="search-engine-select" multiple data-placeholder="{{ __('messages.any') }}">
                                @foreach($fuelTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(in_array($value, (array) ($filters['fuel_type'] ?? []), true))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="search-transmission">{{ __('messages.transmission') }}</label>
                            <select id="search-transmission" name="transmission[]" class="search-engine-select" multiple data-placeholder="{{ __('messages.any') }}">
                                @foreach($transmissions as $value => $label)
                                    <option value="{{ $value }}" @selected(in_array($value, (array) ($filters['transmission'] ?? []), true))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @once
                        <link rel="stylesheet" href="{{ asset('vendor/select2/select2.min.css') }}">
                        <style>
                            .search-engine-pair .select2-container { width: 100% !important; }
                            .search-engine-pair .select2-container--default .select2-selection--multiple {
                                background: var(--color-surface);
                                border: 1px solid var(--color-border);
                                border-radius: 0.5rem;
                                min-height: 2.5rem;
                                padding: 2px 28px 2px 6px;
                            }
                            .search-engine-pair .select2-container--default.select2-container--focus .select2-selection--multiple {
                                border-color: #2563eb;
                                box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
                                outline: none;
                            }
                            .search-engine-pair .select2-container--default .select2-selection--multiple .select2-selection__choice {
                                background: var(--color-surface-3);
                                border: 1px solid var(--color-border);
                                border-radius: 999px;
                                color: var(--color-text);
                                margin-top: 4px;
                                padding: 1px 8px 1px 2px;
                            }
                            .search-engine-pair .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
                                border: 0;
                                background: transparent;
                                color: var(--color-text-muted);
                                padding: 0 4px;
                            }
                            .search-engine-pair .select2-container--default .select2-selection--multiple .select2-selection__choice__display { padding-left: 2px; }
                            .search-engine-pair .select2-container--default .select2-selection--multiple .select2-search__field {
                                color: var(--color-text);
                                font-family: inherit;
                                font-size: 14px;
                                margin-top: 6px;
                            }
                            .search-engine-pair .select2-container--default .select2-selection--multiple .select2-selection__clear {
                                color: var(--color-text-muted);
                                height: 2.25rem;
                                margin-right: 6px;
                            }
                            .select2-container--open { z-index: 60; }
                            .select2-container--default .select2-dropdown {
                                background: var(--color-surface);
                                border-color: var(--color-border);
                                color: var(--color-text);
                                border-radius: 0.5rem;
                                overflow: hidden;
                                z-index: 60;
                            }
                            .select2-container--default .select2-results__option { color: var(--color-text); padding: 8px 12px; }
                            .select2-container--default .select2-results__option--selected { background: var(--color-surface-3); }
                            .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable { background: #1d4ed8; color: #fff; }
                            .select2-container--default .select2-search--dropdown .select2-search__field {
                                background: var(--color-surface);
                                color: var(--color-text);
                                border-color: var(--color-border);
                                border-radius: 0.375rem;
                            }
                        </style>
                        @push('scripts')
                            <script src="{{ asset('vendor/select2/jquery.min.js') }}"></script>
                            <script src="{{ asset('vendor/select2/select2.min.js') }}"></script>
                            <script>
                                (function () {
                                    if (!window.jQuery || !jQuery.fn.select2) return;
                                    jQuery('select.search-engine-select').each(function () {
                                        var field = jQuery(this);
                                        if (field.data('select2')) return;
                                        field.select2({
                                            width: '100%',
                                            placeholder: field.attr('data-placeholder') || '',
                                            closeOnSelect: false,
                                            allowClear: true
                                        });
                                    });
                                })();
                            </script>
                        @endpush
                    @endonce
                @endif
            </div>

            <div class="min-w-0 space-y-4">
                <div>
                    <label class="label">{{ __('messages.year_from') }} / {{ __('messages.year_to') }}</label>
                    <div class="flex gap-2">
                        <select name="year_from" class="input">
                            <option value="">{{ __('messages.from') }}</option>
                            @for($y = $currentYear; $y >= 1990; $y--)
                                <option value="{{ $y }}" @selected(($filters['year_from'] ?? '') == $y)>{{ $y }}</option>
                            @endfor
                        </select>
                        <select name="year_to" class="input">
                            <option value="">{{ __('messages.to') }}</option>
                            @for($y = $currentYear; $y >= 1990; $y--)
                                <option value="{{ $y }}" @selected(($filters['year_to'] ?? '') == $y)>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </div>

                @if($scope === SearchScope::Listings)
                    <div x-data="{ pricingType: @js($searchPricingType) }">
                        <label class="label">{{ __('messages.pricing_type') }}</label>
                        <select name="pricing_type" class="input" x-model="pricingType">
                            <option value="" @selected($searchPricingType === '')>{{ __('messages.pricing_all') }}</option>
                            <option value="negotiable" @selected($searchPricingType === 'negotiable')>{{ __('messages.pricing_negotiable') }}</option>
                            <option value="priced" @selected($searchPricingType === 'priced')>{{ __('messages.pricing_priced') }}</option>
                            <option value="auction" @selected($searchPricingType === 'auction')>{{ __('messages.pricing_auction') }}</option>
                        </select>
                        <div class="mt-4" x-show="pricingType !== 'negotiable'" @if($searchPricingType === 'negotiable') x-cloak @endif>
                            <label class="label">
                                {{ __('messages.price_from') }} / {{ __('messages.price_to') }}
                                ({{ $priceCurrency }})
                            </label>
                            <div class="flex gap-2">
                                <input type="number" name="price_from" value="{{ $filters['price_from'] ?? '' }}" class="input" placeholder="{{ __('messages.from') }}" @disabled($searchPricingType === 'negotiable') :disabled="pricingType === 'negotiable'">
                                <input type="number" name="price_to" value="{{ $filters['price_to'] ?? '' }}" class="input" placeholder="{{ __('messages.to') }}" @disabled($searchPricingType === 'negotiable') :disabled="pricingType === 'negotiable'">
                            </div>
                        </div>
                    </div>
                @else
                    <div>
                        <label class="label">
                            {{ __('messages.price_from') }} / {{ __('messages.price_to') }}
                            ({{ $priceCurrency }})
                        </label>
                        <div class="flex gap-2">
                            <input type="number" name="price_from" value="{{ $filters['price_from'] ?? '' }}" class="input" placeholder="{{ __('messages.from') }}">
                            <input type="number" name="price_to" value="{{ $filters['price_to'] ?? '' }}" class="input" placeholder="{{ __('messages.to') }}">
                        </div>
                    </div>
                @endif
            </div>

            @if($scope === SearchScope::Listings)
                <div class="min-w-0">
                    <x-location-switch :location-type="$locationType" />
                    <div class="mt-3" x-show="locationType === 'bg'" @if($locationType !== 'bg') x-cloak @endif>
                        <label class="label">{{ __('messages.location_region') }}</label>
                        <button type="button" class="input search-picker-trigger" @click="openCounties()">
                            <span x-text="placeSummary || labels.any">{{ $placeSummary !== '' ? $placeSummary : __('messages.any') }}</span>
                            <x-icon name="chevron-right" class="h-4 w-4" />
                        </button>
                    </div>
                    <div class="mt-3" x-show="locationType === 'abroad'" @if($locationType !== 'abroad') x-cloak @endif>
                        <label class="label">{{ __('messages.location_country') }}</label>
                        <select name="country_code" class="input" x-model="countryCode" @disabled($locationType !== 'abroad') :disabled="locationType !== 'abroad'">
                            <option value="">{{ __('messages.any') }}</option>
                            @foreach($countries as $country)
                                <option value="{{ $country['code'] }}" @selected($countryCode === $country['code'])>{{ $country['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="region_id" value="{{ $filters['region_id'] ?? '' }}" x-bind:value="regionId" @disabled($locationType !== 'bg') :disabled="locationType !== 'bg'">
                    <input type="hidden" name="city" value="{{ $filters['city'] ?? '' }}" x-bind:value="city" @disabled($locationType !== 'bg') :disabled="locationType !== 'bg'">
                </div>
            @endif
        </div>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-3">
        <button type="submit" class="btn-primary">{{ __('messages.search') }}</button>
        @if($showExtendedToggle && $scope === SearchScope::Listings)
            <button type="button" @click="extended = !extended" class="btn-secondary">
                <span x-text="extended ? '−' : '+'"></span> {{ __('messages.search_extended') }}
            </button>
        @endif
        @unless(auth()->check() && \App\Support\ActingProfile::companyMenu())
            <a
                href="{{ auth()->check() ? route('saved-searches.index') : route('login', ['redirect' => route('saved-searches.index')]) }}"
                class="btn-secondary"
                title="{{ __('messages.saved_searches_subtitle') }}"
            >
                <x-icon name="bell" class="h-4 w-4" /> {{ __('messages.saved_searches') }}
            </a>
            <a
                href="{{ auth()->check() ? route('search-history.index') : route('login', ['redirect' => route('search-history.index')]) }}"
                class="btn-secondary"
                title="{{ __('messages.search_history_subtitle') }}"
            >
                <x-icon name="clock" class="h-4 w-4" /> {{ __('messages.search_history') }}
            </a>
        @endunless
    </div>

    @if($scope === SearchScope::Listings)
        <div
            @class([
                'mt-6 border-t border-[var(--color-border)] pt-6',
                'hidden' => ! $showExtendedToggle && ! $extendedOpen,
            ])
            @if($showExtendedToggle)
                x-show="extended" x-cloak
            @endif
        >
            <div class="grid gap-6 lg:grid-cols-3">
                <div
                    x-data="mileageMax(0, 300000, @js(isset($filters['mileage_to']) && $filters['mileage_to'] !== '' ? (int) $filters['mileage_to'] : null), @js(__('messages.mileage_any')), @js(__('messages.km')))"
                >
                    <label class="label">{{ __('messages.mileage_up_to') }}</label>
                    <div class="mileage-range">
                        <div class="mileage-range__track">
                            <div class="mileage-range__fill" :style="fillStyle"></div>
                            <input type="range" class="mileage-range__input" min="0" max="300000" step="1000" x-model.number="value" @input="onInput">
                        </div>
                        <div class="mt-2 text-sm text-[var(--color-text-muted)]">
                            <span x-text="label"></span>
                        </div>
                    </div>
                    <input type="hidden" name="mileage_from" value="">
                    <input type="hidden" name="mileage_to" :value="hiddenTo">
                </div>

            </div>

            <div class="mt-6">
                <label class="label">{{ __('messages.features') }}</label>
                <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @foreach($featureCategories as $category)
                        <div class="rounded-lg border border-[var(--color-border)] p-3">
                            <h4 class="mb-2 text-sm font-semibold">{{ $category->name }}</h4>
                            <div class="max-h-36 space-y-1 overflow-y-auto text-sm">
                                @foreach($category->features as $feature)
                                    <label class="flex items-start gap-2">
                                        <input type="checkbox" name="features[]" value="{{ $feature->id }}"
                                               @checked(in_array($feature->id, array_map('intval', (array)($filters['features'] ?? []))))>
                                        <span>{{ $feature->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="price_negotiable" value="1" @checked($filters['price_negotiable'] ?? false)> {{ __('messages.negotiable') }}</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="has_vin" value="1" @checked($filters['has_vin'] ?? false)> VIN</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="has_video" value="1" @checked($filters['has_video'] ?? false)> Video</label>
            </div>
        </div>
    @endif

    @if($picker)
        <x-search-filter-modals
            :show-place="$scope === SearchScope::Listings"
            :show-fuel="false"
            :picks="$make['picks']"
        />
    @endif
</form>