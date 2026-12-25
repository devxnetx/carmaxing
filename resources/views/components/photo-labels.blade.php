@props(['listing'])

@php
    $highlight = $listing->promotionHighlight();
@endphp

@if($highlight || $listing->isNewAd())
    <div {{ $attributes->class(['photo-labels']) }}>
        @if($highlight)
            <span class="photo-label photo-label-top">{{ __('messages.promoted_label') }} · {{ $highlight['name'] }}</span>
        @endif
        <x-new-ad-badge :listing="$listing" />
    </div>
@endif
