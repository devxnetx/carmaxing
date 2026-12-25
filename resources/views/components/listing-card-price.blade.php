@props(['listing', 'live' => false])

<div {{ $attributes->class(['listing-card-price-row']) }}>
    @if($listing->showsNegotiablePrice())
        <div class="listing-card-price is-text">{{ __('messages.pricing_negotiable') }}</div>
    @else
        <div class="listing-card-price" @if($live) data-auction-price @endif>{{ number_format($listing->price) }} {{ __('messages.eur') }}</div>
        <div class="listing-card-bgn" @if($live) data-auction-bgn @endif>{{ number_format($listing->priceInBgn()) }} {{ __('messages.bgn') }}</div>
    @endif
</div>
