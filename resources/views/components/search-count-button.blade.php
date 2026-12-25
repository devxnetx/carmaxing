@props(['icon' => false, 'locationType' => 'bg'])

@php
    $count = app(\App\Services\ListingSearchService::class)->count(request()->duplicate()->merge(['location_type' => $locationType]));
    $label = trans_choice('messages.search_show_count', $count, ['count' => number_format($count)]);
@endphp

<button type="submit" {{ $attributes->class(['btn-primary search-count-button']) }} x-data="searchCount(@js(route('search.count')), @js($label))" :aria-busy="loading">
    @if($icon)
        <x-icon name="search" class="h-4 w-4" />
    @endif
    <span x-text="label" aria-live="polite">{{ $label }}</span>
</button>
