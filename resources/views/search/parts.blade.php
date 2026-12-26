@extends('layouts.app')

@php
    use App\Support\CarParts;

    $found = trans_choice('messages.parts_found', $listings->total(), ['count' => number_format($listings->total())]);
    $heading = $dealer ? __('messages.parts_of_dealer', ['name' => $dealer->name]) : __('messages.parts_search_title');
    $otherBrand = $brands->firstWhere('is_other', true)?->id;
    $regionId = (int) ($filters['region_id'] ?? 0);
    $currentYear = (int) date('Y');
@endphp

@section('title', $heading.' — '.config('app.name'))
@section('meta_description', __('messages.parts_search_lead'))
@section('canonical', route('search.parts'))

@section('content')
<div class="mx-auto max-w-7xl px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ $heading }}</h1>
    <p class="page-lead mb-4">{{ __('messages.parts_search_lead') }}</p>

    <x-market-scopes active="parts" />

    <form method="GET" action="{{ route('search.parts') }}" class="card parts-search p-4 sm:p-5">
        @if($dealer)
            <input type="hidden" name="company_id" value="{{ $dealer->id }}">
        @endif
        <div class="parts-search-car" x-data="listingBrandModel(@js($filters['brand_id'] ?? null), @js($filters['model_id'] ?? null), null)">
            <div class="min-w-0">
                <label class="label" for="parts-brand">{{ __('messages.brand') }}</label>
                <select id="parts-brand" name="brand_id" class="input" x-model="brandId" @change="loadModels($event.target.value)">
                    <option value="">{{ __('messages.any') }}</option>
                    @foreach($brands as $brand)
                        <option value="{{ $brand->id }}" @selected((int) ($filters['brand_id'] ?? 0) === $brand->id)>{{ $brand->name }}@if($brandCounts[$brand->id] ?? 0) ({{ $brandCounts[$brand->id] }})@endif</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="label" for="parts-model">{{ __('messages.model') }}</label>
                <select id="parts-model" name="model_id" class="input" x-model="modelId" :disabled="loading || !brandId">
                    <option value="">{{ __('messages.any') }}</option>
                    <template x-for="s in series" :key="'s'+s.id">
                        <optgroup :label="s.name">
                            <template x-for="c in s.children" :key="c.id">
                                <option :value="String(c.id)" x-text="c.name" :selected="String(c.id) === modelId"></option>
                            </template>
                        </optgroup>
                    </template>
                    <template x-for="m in flatModels" :key="'m'+m.id">
                        <option :value="String(m.id)" x-text="m.name" :selected="String(m.id) === modelId"></option>
                    </template>
                </select>
            </div>
        </div>
        @if($modifications !== [])
            <div class="min-w-0">
                <label class="label" for="parts-modification">{{ __('messages.modification') }}</label>
                <select id="parts-modification" name="modification" class="input">
                    <option value="">{{ __('messages.any') }}</option>
                    @foreach($modifications as $modification)
                        <option value="{{ $modification }}" @selected(($filters['modification'] ?? '') === $modification)>{{ $modification }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="min-w-0">
            <label class="label" for="parts-part">{{ __('messages.part') }}</label>
            <select id="parts-part" name="part" class="input">
                <option value="">{{ __('messages.parts_any') }}</option>
                @foreach(CarParts::options() as $group)
                    <optgroup label="{{ $group['name'] }}">
                        @foreach($group['parts'] as $option)
                            <option value="{{ $option['code'] }}" @selected($part === $option['code'])>{{ $option['name'] }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="min-w-0" role="group" aria-label="{{ __('messages.year') }}">
            <span class="label">{{ __('messages.year') }}</span>
            <div class="range-field">
                @foreach(['year_from' => 'from', 'year_to' => 'to'] as $name => $text)
                    <select name="{{ $name }}" class="input" aria-label="{{ __('messages.'.$name) }}">
                        <option value="">{{ __('messages.'.$text) }}</option>
                        @for($year = $currentYear; $year >= 1990; $year--)
                            <option value="{{ $year }}" @selected(($filters[$name] ?? '') == $year)>{{ $year }}</option>
                        @endfor
                    </select>
                @endforeach
            </div>
        </div>
        <div class="min-w-0">
            <label class="label" for="parts-region">{{ __('messages.oblast') }}</label>
            <select id="parts-region" name="region_id" class="input">
                <option value="">{{ __('messages.any') }}</option>
                @foreach($regions as $region)
                    <option value="{{ $region->id }}" @selected($regionId === $region->id)>{{ $region->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="parts-search-button">
            <button type="submit" class="btn-primary w-full">{{ __('messages.search') }}</button>
        </div>
    </form>

    @if($dealer)
        <a href="{{ route('search.parts', array_diff_key(request()->query(), ['company_id' => 1, 'page' => 1])) }}" class="link-action mt-2">{{ __('messages.parts_clear_dealer') }}</a>
    @endif

    <div class="mt-5">
        <x-search-results-toolbar :total="$listings->total()" :scope="$scope" :show-view-modes="false">
            <strong>{{ $found }}</strong>@if($part && $listings->total()) {{ __('messages.parts_found_with', ['part' => CarParts::nameInText($part)]) }}@endif
        </x-search-results-toolbar>
    </div>

    @if($listings->isEmpty())
        <div class="card mt-4 p-8 text-center text-[var(--color-text-muted)] sm:p-12">{{ $part ? __('messages.parts_none_found') : __('messages.no_results') }}</div>
    @else
        <div class="listing-cards-grid mt-4">
            @foreach($listings as $listing)
                <x-listing-grid-card :listing="$listing" :part="$part" :favorited="in_array($listing->id, $favoritedIds)" />
            @endforeach
        </div>
        <div class="mt-8">{{ $listings->links() }}</div>
    @endif
</div>
@endsection
