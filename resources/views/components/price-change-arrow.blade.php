@props(['change'])

@php
    $dropped = $change->new_price < $change->old_price;
    $label = __($dropped ? 'messages.price_decreased' : 'messages.price_increased').'. '
        .__('messages.price_was', ['old' => number_format($change->old_price), 'new' => number_format($change->new_price)]);
@endphp

<span {{ $attributes->class(['price-change', 'is-down' => $dropped, 'is-up' => ! $dropped]) }} role="img" aria-label="{{ $label }}" title="{{ $label }}">
    <x-icon :name="$dropped ? 'arrow-down' : 'arrow-up'" class="h-4 w-4" />
</span>
