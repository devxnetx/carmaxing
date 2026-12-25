@props(['price', 'estimate'])

@php
    $delta = (int) $estimate['delta'];
    $average = max(1, (int) $estimate['average']);
    // A quarter below or above the average is the end of the scale.
    $share = max(-1, min(1, ($price - $average) / $average / 0.25));
    $position = max(3, min(97, 50 + $share * 50));
    $tone = $delta > 0 ? 'is-good' : ($delta < 0 ? 'is-high' : 'is-fair');
@endphp

<div {{ $attributes->class(['market-gauge', $tone]) }}>
    <p class="market-gauge-text">
        @if($delta > 0)
            {{ __('messages.market_value_below', ['amount' => number_format($delta)]) }}
        @elseif($delta < 0)
            {{ __('messages.market_value_above', ['amount' => number_format(abs($delta))]) }}
        @else
            {{ __('messages.market_value_fair') }}
        @endif
    </p>
    <div class="market-gauge-track" aria-hidden="true">
        <span class="market-gauge-mark" style="left: {{ round($position, 1) }}%"></span>
    </div>
    <div class="market-gauge-scale" aria-hidden="true">
        <span>{{ __('messages.market_gauge_low') }}</span>
        <span>{{ __('messages.market_gauge_mid') }}</span>
        <span>{{ __('messages.market_gauge_high') }}</span>
    </div>
    <p class="market-gauge-note">{{ __('messages.market_gauge_average', ['amount' => number_format($average), 'count' => $estimate['sample_size']]) }}</p>
</div>
