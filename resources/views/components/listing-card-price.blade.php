@props(['listing', 'live' => false, 'part' => null])

@php
    $change = $listing->shownPriceChange();
    $wanted = $part && $listing->for_parts ? $listing->parts->firstWhere('part', $part) : null;
@endphp

<div {{ $attributes->class(['listing-card-price-row']) }}>
    @if($wanted)
        <div class="listing-card-price">{{ $wanted->priceLabel() }}</div>
        <div class="listing-card-price-note">{{ $wanted->name() }}</div>
    @elseif($listing->for_parts)
        @php $partsLeft = $listing->parts->reject->isSold()->count(); @endphp
        <div class="listing-card-price is-text">{{ trans_choice('messages.parts_count', $partsLeft, ['count' => $partsLeft]) }}</div>
        @unless($listing->showsNegotiablePrice())
            <div class="listing-card-price-note">{{ __('messages.parts_whole_car_price', ['price' => number_format($listing->price)]) }}</div>
        @endunless
    @elseif($listing->showsNegotiablePrice())
        <div class="listing-card-price is-text">{{ __('messages.pricing_negotiable') }}</div>
    @else
        <div class="listing-card-price" @if($live) data-auction-price @endif>{{ number_format($listing->price) }} {{ __('messages.eur') }}@if($change)<x-price-change-arrow :change="$change" />@endif</div>
        @if($listing->priceIncludesVat())
            <div class="listing-card-price-note" title="{{ __('messages.price_vat_included') }}">{{ __('messages.price_vat_short') }}</div>
        @endif
    @endif
</div>
