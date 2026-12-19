@props([
    'regions',
    'brands',
    'brandCounts' => [],
    'regionCounts' => [],
    'filters' => [],
])

@php
    $region = collect($regions)->firstWhere('id', (int) ($filters['region_id'] ?? 0));
    $brand = collect($brands)->firstWhere('id', (int) ($filters['brand_id'] ?? 0));
    $locationValue = collect([$region?->name, $filters['city'] ?? null])->filter()->implode(', ');
    $brandValue = $brand?->name ?? '';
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
    $canClear = $locationValue !== '' || $brandValue !== '' || $yearValue !== '' || $priceValue !== ''
        || ! empty($filters['series_ids']) || ! empty($filters['model_ids']);
    $currentYear = (int) date('Y');
@endphp

<form method="GET" action="{{ route('search') }}" class="app-search" x-data="{ open: null }">
    <style>
        .app-search { background: var(--color-surface); padding-bottom: 5.5rem; }
        .app-search-row { display: flex; width: 100%; align-items: center; gap: 12px; padding: 14px 16px; text-align: left; background: transparent; border: 0; border-bottom: 1px solid var(--color-border); color: inherit; }
        .app-search-copy { min-width: 0; flex: 1; }
        .app-search-label { display: block; font-size: 15px; color: var(--color-text-muted); }
        .app-search-value { display: block; margin-top: 2px; font-size: 16px; font-weight: 600; }
        .app-search-panel { padding: 0 16px 16px; border-bottom: 1px solid var(--color-border); }
        .app-search-bar { position: fixed; left: 0; right: 0; bottom: calc(4rem + env(safe-area-inset-bottom, 0px)); z-index: 30; display: flex; align-items: center; gap: 8px; padding: 10px 12px; background: var(--color-surface); border-top: 1px solid var(--color-border); }
        .app-search-clear { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; padding: 0 12px; border: 1px solid var(--color-border); border-radius: 10px; font-size: 14px; font-weight: 700; color: var(--color-text-muted); }
        .app-search-clear.is-on { border-color: var(--color-brand-600); color: var(--color-brand-600); }
        .app-search-go { flex: 1; min-height: 48px; border-radius: 10px; }
        @media (max-width: 1023px) {
            body:has(.app-search) { background: var(--color-surface); }
        }
    </style>

    <input type="hidden" name="location_type" value="bg">

    <button type="button" class="app-search-row" @click="open = open === 'region' ? null : 'region'">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.location_region') }}</span>
            @if($locationValue !== '')<span class="app-search-value">{{ $locationValue }}</span>@endif
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-panel" x-show="open === 'region'" x-cloak>
        <div
            class="space-y-3"
            x-data="locationPicker(@js([
                'region_id' => $filters['region_id'] ?? null,
                'city' => $filters['city'] ?? null,
            ]))"
        >
            <select name="region_id" class="input" x-model="regionId" @change="onRegionChange()">
                <option value="">{{ __('messages.any') }}</option>
                @foreach($regions as $item)
                    @php $count = $regionCounts[$item->id] ?? 0; @endphp
                    <option value="{{ $item->id }}" @selected(($filters['region_id'] ?? '') == $item->id)>
                        {{ $item->name }}@if($count > 0) [{{ $count }}]@endif
                    </option>
                @endforeach
            </select>
            <select name="city" class="input" x-model="city" :disabled="!regionId || loadingCities">
                <option value="">{{ __('messages.any') }}</option>
                <template x-for="entry in cities" :key="entry.name">
                    <option :value="entry.name" x-text="entry.name + (entry.count > 0 ? ' [' + entry.count + ']' : '')"></option>
                </template>
            </select>
        </div>
    </div>

    <button type="button" class="app-search-row" @click="open = open === 'brand' ? null : 'brand'">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.brand_and_model') }}</span>
            @if($brandValue !== '')<span class="app-search-value">{{ $brandValue }}</span>@endif
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-panel" x-show="open === 'brand'" x-cloak>
        <div
            x-data="brandModelPicker(
                @js($filters['brand_id'] ?? null),
                @js($filters['series_ids'] ?? []),
                @js($filters['model_ids'] ?? []),
                'listings'
            )"
        >
            <select name="brand_id" class="input" x-model="brandId" @change="loadModels($event.target.value)">
                <option value="">{{ __('messages.any') }}</option>
                @foreach($brands as $item)
                    @php $count = $brandCounts[$item->id] ?? 0; @endphp
                    <option value="{{ $item->id }}" @selected(($filters['brand_id'] ?? '') == $item->id)>
                        {{ $item->name }}@if($count > 0) [{{ $count }}]@endif
                    </option>
                @endforeach
            </select>
            <div class="mt-3 max-h-48 overflow-y-auto rounded-lg border border-[var(--color-border)] p-2 text-sm" :class="!brandId ? 'pointer-events-none opacity-40' : ''">
                <template x-if="loading"><p class="text-xs text-[var(--color-text-muted)]">...</p></template>
                <template x-for="item in flattenedTree" :key="'tree-' + item.node.id">
                    <div :style="'margin-left: ' + (item.depth * 1.25) + 'rem'">
                        <template x-if="item.node.type === 'series'">
                            <label class="mb-1 flex items-center gap-2 font-medium">
                                <input type="checkbox" name="series_ids[]" :value="item.node.id" :checked="hasSeriesId(item.node.id)" :disabled="!brandId" @change="toggleSeries(item.node.id, descendantModelIds(item.node))">
                                <span x-text="item.node.name"></span>
                            </label>
                        </template>
                        <template x-if="item.node.type === 'model'">
                            <label class="mb-1 flex items-center gap-2">
                                <input type="checkbox" name="model_ids[]" :value="item.node.id" :checked="hasModelId(item.node.id)" :disabled="!brandId" @change="toggleModel(item.node.id)">
                                <span x-text="item.node.name"></span>
                            </label>
                        </template>
                    </div>
                </template>
                <template x-for="m in flatModels" :key="m.id">
                    <label class="mb-1 flex items-center gap-2">
                        <input type="checkbox" name="model_ids[]" :value="m.id" :checked="hasModelId(m.id)" :disabled="!brandId" @change="toggleModel(m.id)">
                        <span x-text="m.name"></span>
                    </label>
                </template>
            </div>
        </div>
    </div>

    <button type="button" class="app-search-row" @click="open = open === 'year' ? null : 'year'">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.year') }}</span>
            @if($yearValue !== '')<span class="app-search-value">{{ $yearValue }}</span>@endif
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-panel" x-show="open === 'year'" x-cloak>
        <div class="flex gap-2">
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

    <button type="button" class="app-search-row" @click="open = open === 'price' ? null : 'price'">
        <span class="app-search-copy">
            <span class="app-search-label">{{ __('messages.price') }}</span>
            @if($priceValue !== '')<span class="app-search-value">{{ $priceValue }}</span>@endif
        </span>
        <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
    </button>
    <div class="app-search-panel" x-show="open === 'price'" x-cloak>
        <div class="flex gap-2">
            <input type="number" name="price_from" value="{{ $priceFrom }}" class="input" placeholder="{{ __('messages.from') }}">
            <input type="number" name="price_to" value="{{ $priceTo }}" class="input" placeholder="{{ __('messages.to') }}">
        </div>
    </div>

    <div class="app-search-bar">
        @if($canClear)
            <a href="{{ route('search.form') }}" class="app-search-clear is-on">{{ __('messages.clear_search') }}</a>
        @else
            <span class="app-search-clear">{{ __('messages.clear_search') }}</span>
        @endif
        <button class="btn-primary app-search-go" type="submit">
            <x-icon name="search" class="h-4 w-4" />
            {{ __('messages.search') }}
        </button>
    </div>
</form>
