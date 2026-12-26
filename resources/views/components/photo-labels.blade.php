@props(['listing'])

@php
    $highlight = $listing->promotionHighlight();
@endphp

@if($listing->for_parts || $highlight || $listing->adExpired() || $listing->isNewAd())
    <div {{ $attributes->class(['photo-labels']) }}>
        @if($listing->for_parts)
            <span class="photo-label photo-label-parts">{{ __('messages.search_scope_parts') }}</span>
        @endif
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
