@props(['listing', 'showFavorite' => true, 'favorited' => false])

@php
    $mainImage = $listing->images->first();
    $photoCount = (int) ($listing->images_count ?? $listing->images->count());
    $title = $listing->composeDisplayTitle();
    $featureExcerpt = $listing->relationLoaded('features')
        ? $listing->features->take(6)->pluck('name')->join(' · ')
        : null;
    $auctionLive = $listing->openAuction() && $listing->auction_ends_at && $listing->auction_ends_at->lte(now()->addHour());
@endphp

<article class="listing-row card group relative overflow-hidden" @if($auctionLive) data-auction-live data-auction-url="{{ route('listings.auction-state', $listing) }}" @endif>
    <a href="{{ route('listings.show', $listing) }}" class="listing-row-link">
        <div class="listing-row-photo">
            @if($mainImage)
                <x-listing-image
                    :image="$mainImage"
                    size="medium"
                    :alt="$title"
                    class="absolute inset-0 h-full w-full object-cover"
                    :width="400"
                    :height="300"
                />
            @else
                <div class="flex h-full items-center justify-center px-2 text-center text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.no_photo') }}</div>
            @endif
            <x-photo-deal :listing="$listing" />
            @if($photoCount > 0)
                <span class="photo-label photo-label-count">{{ __('messages.photo_count_short', ['count' => $photoCount]) }}</span>
            @endif
        </div>

        <div class="listing-row-body">
            <h3 class="listing-card-title listing-row-title group-hover:text-brand-600" title="{{ $title }}">{{ $title }}</h3>
            <x-listing-card-price :listing="$listing" :live="$auctionLive" class="listing-row-price" />
            <x-listing-card-facts :listing="$listing" />
            @if($featureExcerpt)
                <p class="listing-row-features">{{ $featureExcerpt }}</p>
            @endif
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
