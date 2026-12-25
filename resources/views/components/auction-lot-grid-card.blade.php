@props(['lot'])

@php
    $vehicleName = $lot->vehicleName();
    $imageUrl = $lot->mainImageUrl();
    $detailUrl = route('us-auctions.show', $lot);
    $auctionTime = $lot->auctionTimeLabel();
@endphp

<article class="listing-grid-card card group flex h-full flex-col overflow-hidden">
    <a href="{{ $detailUrl }}" class="flex min-h-0 flex-1 flex-col">
        <div class="listing-grid-card-photos-main">
            @if($imageUrl)
                <img
                    src="{{ $imageUrl }}"
                    alt="{{ $vehicleName }}"
                    class="absolute inset-0 h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]"
                    loading="lazy"
                    decoding="async"
                    referrerpolicy="no-referrer"
                >
            @else
                <div class="flex h-full items-center justify-center text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.no_photo') }}</div>
            @endif
            @if($lot->auction_source)
                <span class="photo-label photo-label-count">{{ $lot->auction_source }}</span>
            @endif
        </div>

        <div class="listing-card-body">
            <h3 class="listing-card-title group-hover:text-brand-600" title="{{ $vehicleName }}">{{ $vehicleName }}</h3>
            <div class="listing-card-price-row">
                @if($lot->estimated_min_usd || $lot->estimated_max_usd)
                    <div class="listing-card-price is-text">
                        @if($lot->estimated_min_usd && $lot->estimated_max_usd && $lot->estimated_min_usd !== $lot->estimated_max_usd)
                            ${{ number_format($lot->estimated_min_usd) }}–${{ number_format($lot->estimated_max_usd) }}
                        @else
                            ${{ number_format($lot->estimated_min_usd ?: $lot->estimated_max_usd) }}
                        @endif
                    </div>
                    <div class="listing-card-price-note">{{ __('messages.estimated_value') }}</div>
                @elseif($lot->prebid_price_usd)
                    <div class="listing-card-price">${{ number_format($lot->prebid_price_usd) }}</div>
                    <div class="listing-card-price-note">{{ __('messages.current_bid') }}</div>
                @else
                    <div class="listing-card-price is-text">—</div>
                @endif
            </div>
            <p class="listing-row-features">
                @if($lot->odometer_km)
                    {{ number_format($lot->odometer_km) }} {{ __('messages.km') }}
                @elseif($lot->odometer)
                    {{ number_format($lot->odometer) }} {{ __('messages.miles_short') }}
                @endif
                @if($lot->primary_damage)
                    · {{ $lot->primary_damage }}
                @endif
            </p>
            <div class="listing-card-foot mt-auto">
                <span>{{ $lot->external_lot }}</span>
                <span>{{ $auctionTime ?: '—' }}</span>
            </div>
        </div>
    </a>
</article>
