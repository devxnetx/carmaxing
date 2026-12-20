@props([
    'showPlace' => false,
    'showFuel' => false,
    'picks' => [],
    'fuelOptions' => [],
    'transmissionOptions' => [],
    'fuels' => [],
    'transmissions' => [],
])

<div class="search-make-initial">
    @foreach($picks as $pick)
        @if($pick['all'])
            <input type="hidden" name="brand_ids[]" value="{{ $pick['id'] }}">
        @else
            @foreach($pick['modelIds'] as $modelId)
                <input type="hidden" name="model_ids[]" value="{{ $modelId }}">
            @endforeach
        @endif
    @endforeach
</div>
<template x-for="id in wholeBrandIds" :key="'brand-hidden-' + id">
    <input type="hidden" name="brand_ids[]" :value="id">
</template>
<template x-for="id in pickedModelIds" :key="'model-hidden-' + id">
    <input type="hidden" name="model_ids[]" :value="id">
</template>

<div class="search-picker" :class="{ 'is-full': full }" x-show="modal" x-cloak @click.self="closeModal()">
    <div class="search-picker-backdrop" @click="closeModal()"></div>
    <div class="search-picker-panel" role="dialog" aria-modal="true" @click.stop>
        <div class="search-picker-head">
            <button type="button" class="search-picker-icon" @click="back()" :aria-label="modal === 'models' || modal === 'cities' ? labels.back : labels.close">
                <x-icon name="chevron-left" class="h-5 w-5" x-show="modal === 'models' || modal === 'cities'" />
                <x-icon name="x" class="h-5 w-5" x-show="modal !== 'models' && modal !== 'cities'" />
            </button>
            <h2 class="search-picker-title" x-text="modalTitle"></h2>
        </div>

        <div class="search-picker-find" x-show="modal === 'brands' || modal === 'models' || modal === 'counties' || modal === 'cities'">
            <input type="search" class="input" autocomplete="off" @keydown.enter.prevent
                   x-show="modal === 'brands'" x-model="brandQuery" :placeholder="labels.searchMake">
            <input type="search" class="input" autocomplete="off" @keydown.enter.prevent
                   x-show="modal === 'models'" x-model="modelQuery" :placeholder="labels.searchModel">
            <input type="search" class="input" autocomplete="off" @keydown.enter.prevent
                   x-show="modal === 'counties' || modal === 'cities'" x-model="placeQuery" :placeholder="labels.searchPlace">
        </div>

        <div class="search-picker-body">
            <div x-show="modal === 'brands'">
                <div class="search-picker-chips" x-show="picks.length" x-cloak>
                    <template x-for="pick in picks" :key="'chip-' + pick.id">
                        <button type="button" class="search-picker-chip" @click="removePick(pick.id)">
                            <span x-text="pickLine(pick)"></span>
                            <span aria-hidden="true">×</span>
                        </button>
                    </template>
                </div>
                <button type="button" class="search-picker-row" @click="clearBrands()">
                    <span x-text="labels.any"></span>
                </button>
                <template x-if="popularBrands.length">
                    <div>
                        <div class="search-picker-section" x-text="labels.popular"></div>
                        <template x-for="brand in popularBrands" :key="'popular-' + brand.id">
                            <button type="button" class="search-picker-row" :class="{ 'search-picker-picked': isPicked(brand.id) }" @click="openBrand(brand)">
                                <span x-text="brand.name + (brand.count > 0 ? ' (' + brand.count + ')' : '')"></span>
                                <small x-text="pickMark(brand.id)"></small>
                            </button>
                        </template>
                    </div>
                </template>
                <div class="search-picker-section" x-show="otherBrands.length" x-text="labels.allBrands"></div>
                <template x-for="brand in otherBrands" :key="'brand-' + brand.id">
                    <button type="button" class="search-picker-row" :class="{ 'search-picker-picked': isPicked(brand.id) }" @click="openBrand(brand)">
                        <span x-text="brand.name + (brand.count > 0 ? ' (' + brand.count + ')' : '')"></span>
                        <small x-text="pickMark(brand.id)"></small>
                    </button>
                </template>
            </div>

            <div x-show="modal === 'models'">
                <label class="search-picker-row">
                    <input type="checkbox" :checked="allModelsChecked()" @change="setAllModels($event.target.checked)">
                    <span x-text="labels.allModels"></span>
                </label>
                <p class="search-picker-note" x-show="loadingModels" x-cloak x-text="labels.loading"></p>
                <p class="search-picker-note" x-show="!loadingModels && modelRows.length === 0" x-cloak x-text="labels.noModels"></p>
                <template x-for="item in modelRows" :key="item.key">
                    <label class="search-picker-row" :style="`padding-left:${16 + item.depth * 16}px`">
                        <input type="checkbox" :checked="rowChecked(item)" @change="toggleRow(item)">
                        <span x-text="item.node.name + (item.node.count > 0 ? ' (' + item.node.count + ')' : '')"></span>
                    </label>
                </template>
                <div class="search-picker-find">
                    <button type="button" class="search-picker-chip" @click="removePick(activeBrandId)">
                        <span x-text="labels.remove"></span>
                    </button>
                </div>
            </div>

            @if($showPlace)
                <div x-show="modal === 'counties'">
                    <button type="button" class="search-picker-row" @click="clearPlace()">
                        <span x-text="labels.any"></span>
                    </button>
                    <template x-for="region in filteredRegions" :key="'region-' + region.id">
                        <button type="button" class="search-picker-row" :class="{ 'search-picker-picked': String(regionId) === String(region.id) }" @click="openCounty(region)">
                            <span x-text="region.name + (region.count > 0 ? ' (' + region.count + ')' : '')"></span>
                        </button>
                    </template>
                </div>
                <div x-show="modal === 'cities'">
                    <p class="search-picker-note" x-show="loadingCities" x-cloak x-text="labels.loading"></p>
                    <button type="button" class="search-picker-row" :class="{ 'search-picker-picked': city === '' }" @click="pickCity('')">
                        <span x-text="labels.allCities"></span>
                    </button>
                    <template x-for="entry in filteredCities" :key="entry.name">
                        <button type="button" class="search-picker-row" :class="{ 'search-picker-picked': city === entry.name }" @click="pickCity(entry.name)">
                            <span x-text="entry.name + (entry.count > 0 ? ' (' + entry.count + ')' : '')"></span>
                        </button>
                    </template>
                </div>
            @endif

            @if($showFuel)
                <div x-show="modal === 'fuel'">
                    @foreach($fuelOptions as $value => $label)
                        <label class="search-picker-row">
                            <input type="checkbox" name="fuel_type[]" value="{{ $value }}" x-model="fuels" @checked(in_array($value, $fuels, true))>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <div x-show="modal === 'transmission'">
                    @foreach($transmissionOptions as $value => $label)
                        <label class="search-picker-row">
                            <input type="checkbox" name="transmission[]" value="{{ $value }}" x-model="transmissions" @checked(in_array($value, $transmissions, true))>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="search-picker-foot">
            <button type="button" class="btn-primary" style="width:100%" @click="closeModal()" x-text="labels.done"></button>
        </div>
    </div>
</div>
