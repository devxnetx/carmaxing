@props(['listing'])

@php
    $highlight = $listing->promotionHighlight();
@endphp

@if($highlight || $listing->adExpired() || $listing->isNewAd())
    <div {{ $attributes->class(['photo-labels']) }}>
        @if($highlight)
            <span class="photo-label photo-label-top">{{ __('messages.promoted_label') }} · {{ $highlight['name'] }}</span>
        @endif
        @if($listing->adExpired())
            <span class="photo-label photo-label-new">{{ __('messages.ad_expired_label') }}</span>
        @else
            <x-new-ad-badge :listing="$listing" />
        @endif
    </div>
@endif
