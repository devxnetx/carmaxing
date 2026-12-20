@extends('layouts.app')

@section('title', __('messages.seo_home_title'))
@section('meta_description', __('messages.seo_home_description'))
@section('canonical', route('home'))

@section('content')
<style>
    .home-place { display: flex; flex-direction: column; align-items: center; padding: 16px 16px 18px; text-align: center; }
    .home-place-icon { height: 112px; display: flex; align-items: center; justify-content: center; }
    .home-place-title { margin-top: 8px; font-size: 20px; font-weight: 800; }
    .home-place-meta { margin-top: 6px; display: flex; align-items: center; gap: 6px; font-size: 14px; color: var(--color-text-muted); }
    @media (max-width: 1023px) {
        .home-shell { padding-top: 1rem; padding-bottom: 1rem; }
        .home-more { display: none; }
    }
</style>
<div class="home-shell mx-auto max-w-7xl px-4 py-8">
    <div class="mb-4 space-y-3 lg:hidden">
        @if(\App\Support\Device::isMobile())
            <x-ad-banner :spot="\App\Support\AdSpot::HomeAboveSearch" />
        @endif
        <a href="{{ route('search.form') }}" class="home-place card">
            <span class="home-place-icon" aria-hidden="true">
                <svg width="168" height="112" viewBox="0 0 168 112">
                    <polygon points="4.0,4.0 18.9,13.9 38.3,19.4 60.4,22.3 82.5,17.5 101.8,10.2 121.2,13.9 140.5,11.3 157.1,23.0 164.0,35.9 157.1,54.2 147.4,68.8 151.6,83.5 129.5,90.8 107.4,99.9 82.5,107.3 54.8,108.0 30.0,106.5 13.4,96.3 5.1,78.0 17.5,63.3 5.1,43.2 6.5,23.0 4.0,4.0" fill="var(--color-brand-600)" />
                    <circle cx="78" cy="58" r="16" fill="none" stroke="#ffffff" stroke-width="5" />
                    <line x1="90" y1="70" x2="104" y2="84" stroke="#ffffff" stroke-width="5" stroke-linecap="round" />
                </svg>
            </span>
            <span class="home-place-title">{{ __('messages.search_in_bulgaria') }}</span>
            <span class="home-place-meta">
                <x-icon name="search" class="h-4 w-4" />
                {{ number_format($bulgariaCount) }} {{ __('messages.listings_count_short') }}
            </span>
        </a>
        <a href="{{ route('search.form', ['location_type' => 'abroad']) }}" class="home-place card">
            <span class="home-place-icon" aria-hidden="true">
                <svg width="168" height="112" viewBox="0 0 168 112">
                    <defs>
                        <clipPath id="home-globe-clip">
                            <circle cx="84" cy="56" r="40" />
                        </clipPath>
                    </defs>
                    <circle cx="84" cy="56" r="40" fill="var(--color-brand-600)" />
                    <g clip-path="url(#home-globe-clip)">
                        <ellipse cx="84" cy="56" rx="16" ry="40" fill="none" stroke="#ffffff" stroke-width="3" />
                        <ellipse cx="84" cy="56" rx="32" ry="40" fill="none" stroke="#ffffff" stroke-width="3" />
                        <line x1="44" y1="56" x2="124" y2="56" stroke="#ffffff" stroke-width="3" />
                        <line x1="44" y1="40" x2="124" y2="40" stroke="#ffffff" stroke-width="3" />
                        <line x1="44" y1="72" x2="124" y2="72" stroke="#ffffff" stroke-width="3" />
                        <line x1="84" y1="16" x2="84" y2="96" stroke="#ffffff" stroke-width="3" />
                    </g>
                </svg>
            </span>
            <span class="home-place-title">{{ __('messages.search_outside_bulgaria') }}</span>
            <span class="home-place-meta">
                <x-icon name="search" class="h-4 w-4" />
                {{ number_format($abroadCount) }} {{ __('messages.listings_count_short') }}
            </span>
        </a>
        <a href="{{ route('dealers.index') }}" class="home-place card">
            <span class="home-place-icon" aria-hidden="true">
                <svg width="168" height="112" viewBox="0 0 168 112">
                    <polygon points="34,48 84,16 134,48" fill="var(--color-brand-600)" />
                    <rect x="46" y="46" width="76" height="52" rx="4" fill="var(--color-brand-600)" />
                    <rect x="58" y="58" width="16" height="14" fill="#ffffff" />
                    <rect x="94" y="58" width="16" height="14" fill="#ffffff" />
                    <rect x="76" y="70" width="16" height="28" fill="#ffffff" />
                </svg>
            </span>
            <span class="home-place-title">{{ __('messages.dealers_nav') }}</span>
            <span class="home-place-meta">
                <x-icon name="search" class="h-4 w-4" />
                {{ number_format($dealerCount) }} {{ __('messages.dealers_count_label') }}
            </span>
        </a>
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
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ __('tenders.expiring_soon') }}</h2>
                <a href="{{ route('tenders.index') }}" class="text-sm text-brand-600 hover:underline">{{ __('tenders.browse') }} →</a>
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
            <h2 class="mb-4 text-lg font-semibold">{{ __('messages.recently_viewed') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach($recentlyViewed as $listing)
                    <x-recently-viewed-pill :listing="$listing" />
                @endforeach
            </div>
        </section>
    @endif
    </div>

    @if($newestListings->isNotEmpty())
        <section>
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ __('messages.newest_cars') }}</h2>
                <a href="{{ route('listings.newest') }}" class="home-more text-sm text-brand-600 hover:underline">{{ __('messages.browse_more') }} →</a>
            </div>
            <div class="listing-cards-grid">
                <x-listing-card-loop :listings="$newestListings" :favorited-ids="$favoritedIds" />
            </div>
        </section>
    @endif
</div>
@endsection