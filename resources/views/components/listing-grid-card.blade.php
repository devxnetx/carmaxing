@props(['listing', 'showFavorite' => true, 'favorited' => false])

@php
    $mainImage = $listing->images->first();
    $photoCount = (int) ($listing->images_count ?? $listing->images->count());
    $title = $listing->composeDisplayTitle();
    $auctionLive = $listing->openAuction() && $listing->auction_ends_at && $listing->auction_ends_at->lte(now()->addHour());
@endphp

<article class="listing-grid-card card group relative flex h-full flex-col overflow-hidden" @if($auctionLive) data-auction-live data-auction-url="{{ route('listings.auction-state', $listing) }}" @endif>
    <a href="{{ route('listings.show', $listing) }}" class="flex min-h-0 flex-1 flex-col">
        <div class="listing-grid-card-photos-main">
            @if($mainImage)
                <x-listing-image
                    :image="$mainImage"
                    size="medium"
                    :alt="$title"
                    class="absolute inset-0 h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]"
                    :width="400"
                    :height="300"
                />
            @else
                <div class="flex h-full items-center justify-center text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.no_photo') }}</div>
            @endif
            <x-photo-deal :listing="$listing" />
            @if($photoCount > 0)
                <span class="photo-label photo-label-count">{{ __('messages.photo_count_short', ['count' => $photoCount]) }}</span>
            @endif
        </div>

        <div class="listing-card-body">
            <h3 class="listing-card-title group-hover:text-brand-600" title="{{ $title }}">{{ $title }}</h3>
            <x-listing-card-price :listing="$listing" :live="$auctionLive" />
            <x-listing-card-facts :listing="$listing" />
            <x-listing-card-trust :listing="$listing" />
            <x-listing-card-foot :listing="$listing" />
        </div>
    </a>

    <x-photo-labels :listing="$listing" />
    @if($showFavorite)
        <x-photo-actions :listing="$listing" :favorited="$favorited" />
    @endif
    @if($auctionLive)
        <x-auction-live-poll />
    @endif
</article>
