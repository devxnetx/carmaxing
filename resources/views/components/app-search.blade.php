@props([
    'regions',
    'brands',
    'brandCounts' => [],
    'regionCounts' => [],
    'countries' => [],
    'filters' => [],
])

@php
    use App\Services\SearchMakeFilter;

    $make = SearchMakeFilter::present($filters);
    $fuelTypes = SearchMakeFilter::fuelOptions();
    $transmissions = SearchMakeFilter::transmissionOptions();
    $selectedFuels = array_values((array) ($filters['fuel_type'] ?? []));
    $selectedTransmissions = array_values((array) ($filters['transmission'] ?? []));
    $region = collect($regions)->firstWhere('id', (int) ($filters['region_id'] ?? 0));
    $placeSummary = collect([$region?->name, $filters['city'] ?? null])->filter()->implode(', ');
    $locationType = ($filters['location_type'] ?? '') === 'abroad' ? 'abroad' : 'bg';
    $countryCode = $locationType === 'abroad' ? strtoupper((string) ($filters['country_code'] ?? '')) : '';
    $fuelSummary = collect($fuelTypes)->filter(fn ($label, $value) => in_array($value, $selectedFuels, true))->implode(', ');
    $transmissionSummary = collect($transmissions)->filter(fn ($label, $value) => in_array($value, $selectedTransmissions, true))->implode(', ');
    $yearFrom = $filters['year_from'] ?? '';
    $yearTo = $filters['year_to'] ?? '';
    $yearValue = $yearFrom && $yearTo ? $yearFrom.' – '.$yearTo : ($yearFrom ? __('messages.from').' '.$yearFrom : ($yearTo ? __('messages.to').' '.$yearTo : ''));
    $priceFrom = $filters['price_from'] ?? '';
    $priceTo = $filters['price_to'] ?? '';
    $priceText = function ($value) {
        return $value === '' || $value === null ? '' : number_format((float) $value);
    };
    $priceValue = $priceFrom !== '' && $priceTo !== ''
        ? $priceText($priceFrom).' – '.$priceText($priceTo).' '.__('messages.eur')
        : ($priceFrom !== '' ? __('messages.from').' '.$priceText($priceFrom).' '.__('messages.eur') : ($priceTo !== '' ? __('messages.to').' '.$priceText($priceTo).' '.__('messages.eur') : ''));
    $pricingType = (string) ($filters['pricing_type'] ?? '');
    if (! in_array($pricingType, ['negotiable', 'priced', 'auction'], true)) {
        $pricingType = '';
    }
    $canClear = $placeSummary !== '' || $make['summary'] !== '' || $yearValue !== '' || $priceValue !== '' || $pricingType !== ''
        || $fuelSummary !== '' || $transmissionSummary !== ''
        || $locationType === 'abroad' || $countryCode !== ''
        || ! empty($filters['series_ids']) || ! empty($filters['model_ids']) || ! empty($filters['brand_ids']);
    $currentYear = (int) date('Y');
    $picker = [
        'extended' => false,
        'full' => true,
        'scope' => 'listings',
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
        'fuels' => $selectedFuels,
        'transmissions' => $selectedTransmissions,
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
@endphp

<x-search-filter-runtime />

<form method="GET" action="{{ route('search') }}" class="app-search" x-data="catalogFilters(@js($picker))">
    <style>
        .app-search { background: var(--color-surface); padding-bottom: 5.5rem; }
        .app-search-row { display: flex; width: 100%; align-items: center; gap: 12px; padding: 14px 16px; text-align: left; background: transparent; border: 0; border-bottom: 1px solid var(--color-border); color: inherit; }
        .app-search-copy { min-width: 0; flex: 1; }
        .app-search-label { display: block; font-size: 13px; font-weight: 600; line-height: 18px; color: var(--color-text-muted); }
        .app-search-value { display: block; margin-top: 2px; font-size: 16px; font-weight: 600; line-height: 22px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .app-search-row { min-height: 68px; }
        .app-search-panel { padding: 0 16px 16px; border-bottom: 1px solid var(--color-border); }
        .app-search-bar { position: fixed; left: 0; right: 0; bottom: var(--phone-nav-space); z-index: 30; display: flex; align-items: center; gap: 8px; padding: 10px 12px; background: var(--color-surface); border-top: 1px solid var(--color-border); }
        .app-search-clear { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 0 16px; border: 1px solid var(--color-border); border-radius: 10px; font-size: 14px; font-weight: 700; color: var(--color-text-muted); }
        .app-search-clear.is-on { border-color: var(--color-brand-600); color: var(--color-link); }
        .app-search-go { flex: 1; min-height: 48px; border-radius: 10px; }
        .app-search-switch { padding: 23px 16px 12px; border-bottom: 1px solid var(--color-border); }
        .app-search-country { padding: 0 16px 14px; border-bottom: 1px solid var(--color-border); }
        @media (max-width: 1023px) {
            body:has(.app-search) { background: var(--color-surface); }
        }
    </style>

    <div class="app-search-switch">
        <x-location-switch :location-type="$locationType" />
    </div>
    <button type="button" class="app-search-row" @click="openCounties()" x-show="locationType === 'bg'" @if($locationType !== 'bg') x-cloak @endif>
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.location_region') }}</span>
            <span class="app-search-value" x-text="placeSummary || labels.any">{{ $placeSummary !== '' ? $placeSummary : __('messages.any') }}</span>
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-country" x-show="locationType === 'abroad'" @if($locationType !== 'abroad') x-cloak @endif>
        <label class="app-search-label" for="app-search-country">{{ __('messages.location_country') }}</label>
        <select id="app-search-country" name="country_code" class="input mt-2" x-model="countryCode" @disabled($locationType !== 'abroad') :disabled="locationType !== 'abroad'">
            <option value="">{{ __('messages.any') }}</option>
            @foreach($countries as $country)
                <option value="{{ $country['code'] }}" @selected($countryCode === $country['code'])>{{ $country['name'] }}</option>
            @endforeach
        </select>
    </div>
    <input type="hidden" name="region_id" value="{{ $filters['region_id'] ?? '' }}" x-bind:value="regionId" @disabled($locationType !== 'bg') :disabled="locationType !== 'bg'">
    <input type="hidden" name="city" value="{{ $filters['city'] ?? '' }}" x-bind:value="city" @disabled($locationType !== 'bg') :disabled="locationType !== 'bg'">

    <button type="button" class="app-search-row" @click="openBrands()">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.brand_and_model') }}</span>
            <span class="app-search-value" x-text="brandSummary || labels.any">{{ $make['summary'] !== '' ? $make['summary'] : __('messages.any') }}</span>
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>

    <div class="app-search-split search-engine-pair">
        <button type="button" class="app-search-row" @click="openModal('fuel')">
            <span class="app-search-copy">
                <span class="app-search-label">{{ __('messages.fuel_type') }}</span>
                <span class="app-search-value" x-text="fuelSummary || labels.any">{{ $fuelSummary !== '' ? $fuelSummary : __('messages.any') }}</span>
            </span>
            <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
        </button>
        <button type="button" class="app-search-row" @click="openModal('transmission')">
            <span class="app-search-copy">
                <span class="app-search-label">{{ __('messages.transmission') }}</span>
                <span class="app-search-value" x-text="transmissionSummary || labels.any">{{ $transmissionSummary !== '' ? $transmissionSummary : __('messages.any') }}</span>
            </span>
            <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
        </button>
    </div>

    <button type="button" class="app-search-row" @click="togglePanel('year')">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.year') }}</span>
            <span class="app-search-value">{{ $yearValue !== '' ? $yearValue : __('messages.any') }}</span>
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-panel" x-show="panel === 'year'" x-cloak>
        <div class="range-field">
            <select name="year_from" class="input">
                <option value="">{{ __('messages.from') }}</option>
                @for($y = $currentYear; $y >= 1990; $y--)
                    <option value="{{ $y }}" @selected($yearFrom == $y)>{{ $y }}</option>
                @endfor
            </select>
            <select name="year_to" class="input">
                <option value="">{{ __('messages.to') }}</option>
                @for($y = $currentYear; $y >= 1990; $y--)
                    <option value="{{ $y }}" @selected($yearTo == $y)>{{ $y }}</option>
                @endfor
            </select>
        </div>
    </div>

    <div x-data="{ pricingType: @js($pricingType) }">
        <button type="button" class="app-search-row" @click="togglePanel('price')">
            <span class="app-search-copy">
                <span class="app-search-label">{{ __('messages.price') }}</span>
                <span class="app-search-value" x-show="pricingType === 'negotiable'" @if($pricingType !== 'negotiable') x-cloak @endif>{{ __('messages.search_no_price') }}</span>
                <span class="app-search-value" x-show="pricingType === 'priced'" @if($pricingType !== 'priced') x-cloak @endif>{{ __('messages.pricing_priced') }}@if($priceValue !== '') · {{ $priceValue }}@endif</span>
                <span class="app-search-value" x-show="pricingType === 'auction'" @if($pricingType !== 'auction') x-cloak @endif>{{ __('messages.pricing_auction') }}@if($priceValue !== '') · {{ $priceValue }}@endif</span>
                <span class="app-search-value" x-show="pricingType === ''" @if($pricingType !== '') x-cloak @endif>{{ $priceValue !== '' ? $priceValue : __('messages.pricing_all') }}</span>
            </span>
            <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
        </button>
        <div class="app-search-panel" x-show="panel === 'price'" x-cloak>
            <label class="label">{{ __('messages.pricing_type') }}</label>
            <select name="pricing_type" class="input" x-model="pricingType">
                <option value="" @selected($pricingType === '')>{{ __('messages.pricing_all') }}</option>
                <option value="negotiable" @selected($pricingType === 'negotiable')>{{ __('messages.search_no_price') }}</option>
                <option value="priced" @selected($pricingType === 'priced')>{{ __('messages.pricing_priced') }}</option>
                <option value="auction" @selected($pricingType === 'auction')>{{ __('messages.pricing_auction') }}</option>
            </select>
            <div class="range-field mt-3" x-show="pricingType !== 'negotiable'" @if($pricingType === 'negotiable') x-cloak @endif>
                <input type="number" name="price_from" value="{{ $priceFrom }}" class="input" placeholder="{{ __('messages.from') }}" @disabled($pricingType === 'negotiable') :disabled="pricingType === 'negotiable'">
                <input type="number" name="price_to" value="{{ $priceTo }}" class="input" placeholder="{{ __('messages.to') }}" @disabled($pricingType === 'negotiable') :disabled="pricingType === 'negotiable'">
            </div>
            <label class="feature-option mt-2" x-show="pricingType === ''" @if($pricingType !== '') x-cloak @endif>
                <input type="checkbox" name="include_unpriced" value="1" @checked($filters['include_unpriced'] ?? false) @disabled($pricingType !== '') :disabled="pricingType !== ''">
                <span>{{ __('messages.search_include_unpriced') }}</span>
            </label>
        </div>
    </div>

    <x-search-filter-modals
        :show-place="true"
        :show-fuel="true"
        :picks="$make['picks']"
        :fuel-options="$fuelTypes"
        :transmission-options="$transmissions"
        :fuels="$selectedFuels"
        :transmissions="$selectedTransmissions"
    />

    <div class="app-search-bar">
        @if($canClear)
            <a href="{{ route('search.form') }}" class="app-search-clear is-on">{{ __('messages.clear_search') }}</a>
        @else
            <span class="app-search-clear">{{ __('messages.clear_search') }}</span>
        @endif
        <x-search-count-button :location-type="$locationType" icon class="app-search-go" />
    </div>
</form>
