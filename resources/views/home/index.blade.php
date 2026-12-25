@extends('layouts.app')

@section('title', __('messages.seo_home_title'))
@section('meta_description', __('messages.seo_home_description'))
@section('canonical', route('home'))

@section('content')
<div class="home-shell mx-auto max-w-7xl px-4 py-4 lg:py-8">
    <div class="mb-6 space-y-3 lg:hidden">
        <h1 class="sr-only">{{ __('messages.seo_home_title') }}</h1>
        <div class="flex items-center gap-2">
            <form method="GET" action="{{ route('search') }}" class="home-quick" role="search">
                <x-icon name="search" class="h-5 w-5 shrink-0 text-[var(--color-text-muted)]" />
                <input type="search" name="q" class="home-quick-input" placeholder="{{ __('messages.search_quick_placeholder') }}" aria-label="{{ __('messages.search') }}" autocomplete="off" enterkeyhint="search">
            </form>
            <a href="{{ route('search.form') }}" class="btn-primary home-quick-filters" aria-label="{{ __('messages.filters') }}">
                <x-icon name="sliders" class="h-5 w-5" />
            </a>
        </div>
        <x-market-scopes pills class="-mx-4 px-4" />
        @if(\App\Support\Device::isMobile())
            <x-ad-banner :spot="\App\Support\AdSpot::HomeAboveSearch" />
        @endif
        @if(\App\Support\Device::isMobile())
            <x-ad-banner :spot="\App\Support\AdSpot::HomeBelowSearch" />
        @endif
    </div>

    <div class="hidden lg:block">
    @unless(\App\Support\Device::isMobile())
        <x-ad-banner :spot="\App\Support\AdSpot::HomeAboveSearch" />
    @endunless

    <section class="mb-10">
        <x-search-form
            :scope="$searchScope"
            :brands="$allBrands"
            :brand-counts="$brandCounts"
            :region-counts="$regionCounts"
            :regions="$regions"
            :feature-categories="$featureCategories"
            :countries="$countries"
            :filters="$filters"
            :show-extended-toggle="true"
            scope-tab-target="home"
        />
    </section>

    @unless(\App\Support\Device::isMobile())
        <x-ad-banner :spot="\App\Support\AdSpot::HomeBelowSearch" />
    @endunless

    @if($expiringTenders->isNotEmpty())
        <section class="mb-10">
            <div class="mb-3 flex items-center justify-between gap-4">
                <h2 class="section-title">{{ __('tenders.expiring_soon') }}</h2>
                <a href="{{ route('tenders.index') }}" class="link-action">{{ __('tenders.browse') }}<x-icon name="chevron-right" class="h-4 w-4" /></a>
            </div>
            <div class="tender-cards-grid">
                @foreach($expiringTenders as $tender)
                    <x-tender-card :tender="$tender" />
                @endforeach
            </div>
        </section>
    @endif

    @if($recentlyViewed->isNotEmpty())
        <section class="mb-10">
            <h2 class="section-title mb-4">{{ __('messages.recently_viewed') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($recentlyViewed as $listing)
                    <x-recently-viewed-pill :listing="$listing" />
                @endforeach
            </div>
        </section>
    @endif
    </div>

    @if($promotedListings->isNotEmpty())
        <section class="mb-10">
            <h2 class="section-title mb-3">{{ __('messages.promoted_cars') }}</h2>
            <div class="listing-cards-grid">
                <x-listing-card-loop :listings="$promotedListings" :favorited-ids="$favoritedIds" />
            </div>
        </section>
    @endif

    @if($newestListings->isNotEmpty())
        <section>
            <div class="mb-3 flex items-center justify-between gap-4">
                <h2 class="section-title">{{ __('messages.newest_cars') }}</h2>
                <a href="{{ route('listings.newest') }}" class="link-action">{{ __('messages.browse_more') }}<x-icon name="chevron-right" class="h-4 w-4" /></a>
            </div>
            <div class="listing-cards-grid">
                <x-listing-card-loop :listings="$newestListings" :favorited-ids="$favoritedIds" :offset="$promotedListings->count()" />
            </div>
        </section>
    @endif
</div>
@endsection