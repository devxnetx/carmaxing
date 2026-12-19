@extends('layouts.app')

@section('title', __('messages.seo_home_title'))
@section('meta_description', __('messages.seo_home_description'))
@section('canonical', route('home'))

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8">
    @php $homeBanner = app(\App\Services\Ads\AdCampaignSelector::class)->show(\App\Support\AdSpot::HomeAboveSearch); @endphp
    <section class="mb-10">
        @if($homeBanner)
            <h1 style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">{{ config('app.name', 'CARMAXING') }}</h1>
            <x-ad-banner :campaign="$homeBanner" />
        @else
            <h1 class="text-3xl font-bold tracking-tight">{{ config('app.name', 'CARMAXING') }}</h1>
            @if($stats['total'] > 0)
                <p class="mt-1 text-sm text-brand-600">{{ number_format($stats['total']) }} {{ __('messages.results') }}</p>
            @endif
        @endif
    </section>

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

    <x-ad-banner :spot="\App\Support\AdSpot::HomeBelowSearch" />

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

    @if($newestListings->isNotEmpty())
        <section>
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ __('messages.newest_cars') }}</h2>
                <a href="{{ route('listings.newest') }}" class="text-sm text-brand-600 hover:underline">{{ __('messages.browse_more') }} →</a>
            </div>
            <div class="listing-cards-grid">
                <x-listing-card-loop :listings="$newestListings" :favorited-ids="$favoritedIds" />
            </div>
        </section>
    @endif
</div>
@endsection