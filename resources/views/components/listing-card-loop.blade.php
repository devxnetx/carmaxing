@props([
    'listings',
    'favoritedIds' => [],
    'layout' => 'grid',
    'offset' => 0,
])

@php app(\App\Services\MarketValueService::class)->preloadDeals($listings); @endphp
@foreach($listings as $listing)
    @if($layout === 'grid')
        <x-listing-grid-card :listing="$listing" :favorited="in_array($listing->id, $favoritedIds)" />
    @else
        <x-listing-result :listing="$listing" :favorited="in_array($listing->id, $favoritedIds)" />
    @endif
    @if(($offset + $loop->iteration) === 4)
        <x-ad-banner :spot="\App\Support\AdSpot::BetweenListingCards" :span="$layout === 'grid'" class="my-2" />
    @endif
@endforeach
