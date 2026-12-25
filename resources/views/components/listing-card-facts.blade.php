@props(['listing'])

@php
    use App\Support\ListingPresenter;

    // Long names have a shorter form so that they fit on every card.
    $fuel = match ($listing->fuel_type) {
        'electric' => __('messages.fuel_electric_short'),
        'plug-in-hybrid' => __('messages.fuel_plug_in_hybrid_short'),
        default => ListingPresenter::fuelLabel($listing->fuel_type),
    };
    $gearbox = $listing->transmission === 'semi-automatic'
        ? __('messages.transmission_semi_short')
        : ListingPresenter::transmissionLabel($listing->transmission);

    $facts = array_filter([
        __('messages.year') => $listing->year,
        __('messages.mileage') => $listing->mileage ? number_format($listing->mileage).' '.__('messages.km') : null,
        __('messages.fuel_type') => $fuel,
        __('messages.euro_standard') => ListingPresenter::euroLabel($listing->euro_standard),
        __('messages.transmission') => $gearbox,
        __('messages.power') => $listing->engine_power_hp ? $listing->engine_power_hp.' '.__('messages.hp') : null,
    ], fn ($value) => filled($value));
@endphp

@if($facts !== [])
    <div {{ $attributes->class(['listing-card-facts']) }}>
        @foreach($facts as $label => $value)
            <span title="{{ $label }}: {{ $value }}">{{ $value }}</span>
        @endforeach
    </div>
@endif
