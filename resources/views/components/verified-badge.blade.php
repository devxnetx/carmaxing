@props(['company'])

@if($company->isVerifiedDealer())
    <span
        {{ $attributes->class(['pill-good']) }}
        title="{{ __('messages.verified_dealer_tooltip') }}"
    >
        <x-icon name="check" class="h-3.5 w-3.5" />
        {{ __('messages.verified_dealer') }}
    </span>
@endif