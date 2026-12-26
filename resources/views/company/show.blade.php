@extends('layouts.app')

@section('title', $company->name . ' — ' . config('app.name'))
@section('meta_description', Str::limit(strip_tags($company->description ?? $company->name), 160))
@section('canonical', route('company.show', $company))

@push('jsonld')
    <x-seo.company-jsonld :company="$company" :listings-count="$listings->total()" />
@endpush

@section('content')
<div class="mx-auto max-w-7xl px-4 py-5 lg:py-8">
    <x-company-profile-card
        :company="$company"
        :listings-count="$listings->total()"
        :linked="false"
        :page-title="true"
    />

    @if($partsCount > 0)
        <a href="{{ route('search.parts', ['company_id' => $company->id]) }}" class="card mt-4 flex items-center gap-3 p-4 font-bold hover:text-brand-600">
            <x-icon name="cog" class="h-5 w-5 shrink-0 text-[var(--color-link)]" />
            <span class="flex-1">{{ trans_choice('messages.parts_dealer_link', $partsCount, ['count' => $partsCount]) }}</span>
            <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
        </a>
    @endif

    <div class="mt-5">
        <form method="GET" class="company-filter card">
            <div class="min-w-0">
                <label class="label" for="brand_id">{{ __('messages.brand') }}</label>
                <select name="brand_id" id="brand_id" class="input">
                    <option value="">{{ __('messages.any') }}</option>
                    @foreach($brands as $brand)
                        <option value="{{ $brand->id }}" @selected(request('brand_id') == $brand->id)>{{ $brand->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label class="label" for="ad_number">{{ __('messages.ad_number') }}</label>
                <input type="number" name="ad_number" id="ad_number" value="{{ is_string(request('ad_number')) ? request('ad_number') : '' }}" placeholder="1042" class="input">
            </div>
            @if(is_string(request('sort')))
                <input type="hidden" name="sort" value="{{ request('sort') }}">
            @endif
            @if(is_string(request('view')))
                <input type="hidden" name="view" value="{{ request('view') }}">
            @endif
            <button type="submit" class="btn-primary">{{ __('messages.search') }}</button>
        </form>

        <x-search-results-toolbar
            :total="$listings->total()"
            :scope="\App\Enums\SearchScope::Listings"
            :show-save-search="false"
            :view-mode="$viewMode"
        />
    </div>

    @if($listings->isEmpty())
        <div class="card mt-6 p-12 text-center text-[var(--color-text-muted)]">{{ __('messages.no_results') }}</div>
    @elseif($viewMode === 'grid')
        <div class="listing-cards-grid mt-4">
            <x-listing-card-loop :listings="$listings" :favorited-ids="$favoritedIds" />
        </div>
        <div class="mt-8">{{ $listings->links() }}</div>
    @else
        <div class="mt-6 flex flex-col gap-3">
            @foreach($listings as $listing)
                <x-listing-result :listing="$listing" :favorited="in_array($listing->id, $favoritedIds)" />
            @endforeach
        </div>
        <div class="mt-8">{{ $listings->links() }}</div>
    @endif
</div>
@endsection