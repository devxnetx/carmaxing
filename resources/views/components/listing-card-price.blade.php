@props(['listing', 'live' => false])

@php $change = $listing->shownPriceChange(); @endphp

<div {{ $attributes->class(['listing-card-price-row']) }}>
    @if($listing->showsNegotiablePrice())
        <div class="listing-card-price is-text">{{ __('messages.pricing_negotiable') }}</div>
    @else
        <div class="listing-card-price" @if($live) data-auction-price @endif>{{ number_format($listing->price) }} {{ __('messages.eur') }}@if($change)<x-price-change-arrow :change="$change" />@endif</div>
        @if($listing->priceIncludesVat())
            <div class="listing-card-price-note" title="{{ __('messages.price_vat_included') }}">{{ __('messages.price_vat_short') }}</div>
        @endif
    @endif
</div>
