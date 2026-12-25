@props(['listing'])

@php
    $company = $listing->company;
    $verified = $company?->isVerifiedDealer();
@endphp

<div {{ $attributes->class(['listing-card-trust']) }}>
    <span @class(['listing-card-seller', 'is-verified' => $verified]) @if($company) title="{{ $company->name }}" @endif>
        @if($verified)
            <x-icon name="check" class="h-3.5 w-3.5 shrink-0" />
            <span>{{ __('messages.verified_dealer') }}</span>
        @else
            <span>{{ $company ? __('messages.dealer_seller').' · '.$company->name : __('messages.private_seller') }}</span>
        @endif
    </span>
    @if($listing->price_negotiable && $listing->hasFixedPrice())
        <span class="pill-muted">{{ __('messages.negotiable') }}</span>
    @endif
</div>
