@props(['listing'])

@if($listing->isNewAd())
    <span
        {{ $attributes->class(['photo-label photo-label-new']) }}
        title="{{ __('messages.new_ad_tooltip', ['days' => config('listings.new_ad_days', 7)]) }}"
    >{{ __('messages.new_ad') }}</span>
@endif
