@props(['listing'])

@if($deal = app(\App\Services\MarketValueService::class)->deal($listing))
    <span {{ $attributes->class(['photo-label photo-label-deal']) }} title="{{ __('messages.deal_below_title') }}">{{ __('messages.deal_below', ['amount' => number_format($deal)]) }}</span>
@endif
