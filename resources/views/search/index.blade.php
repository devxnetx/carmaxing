@extends('layouts.app')

@section('title', $searchSeo['title'])
@section('meta_description', $searchSeo['description'])
@section('canonical', $searchSeo['canonical'])

@push('jsonld')
    <x-seo.breadcrumb-jsonld :items="$searchSeo['breadcrumbs']" />
    <x-seo.search-results-jsonld
        :listings="$listings"
        :name="$searchSeo['heading']"
        :description="$searchSeo['description']"
        :url="$searchSeo['canonical']"
    />
@endpush

@section('content')
<div class="mx-auto max-w-7xl px-4 py-5 lg:py-8">
    <div class="mb-4">
        <h1 class="page-title">{{ $searchSeo['heading'] }}</h1>
        <p class="page-lead">{{ __('messages.search_scope_listings') }}</p>
    </div>

    <x-search-results-toolbar
        :total="$listings->total()"
        :scope="$scope"
        :correct-search-url="$correctSearchUrl"
        :view-mode="$viewMode"
    />

    @if($listings->isEmpty())
        <div class="card mt-6 px-5 py-10 text-center sm:p-12">
            <p class="text-[var(--color-text-muted)]">{{ __('messages.no_results') }}</p>
            @if($widerSearches !== [])
                <p class="mt-4 font-semibold">{{ __('messages.wider_title') }}</p>
                <div class="mt-3 flex flex-col items-center justify-center gap-3 sm:flex-row sm:flex-wrap">
                    @foreach($widerSearches as $wider)
                        <a href="{{ route('search', $wider['filters']) }}" class="btn-secondary w-full sm:w-auto">{{ $wider['label'] }} ({{ number_format($wider['count']) }})</a>
                    @endforeach
                </div>
            @endif
        </div>
    @elseif($viewMode === 'grid')
        <div class="listing-cards-grid mt-4">
            <x-listing-card-loop :listings="$promoted" :favorited-ids="$favoritedIds" />
            <x-listing-card-loop :listings="$listings" :favorited-ids="$favoritedIds" :offset="$promoted->count()" />
        </div>
        <div class="mt-8">{{ $listings->links() }}</div>
    @else
        <div class="mt-6 flex flex-col gap-3">
            <x-listing-card-loop :listings="$promoted" :favorited-ids="$favoritedIds" layout="list" />
            <x-listing-card-loop :listings="$listings" :favorited-ids="$favoritedIds" layout="list" :offset="$promoted->count()" />
        </div>
        <div class="mt-8">{{ $listings->links() }}</div>
    @endif
</div>
@endsection