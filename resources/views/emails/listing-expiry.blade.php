@extends('emails.layout')

@section('preheader', __('emails.expiry.preheader'))

@section('body')
    <x-email.title :eyebrow="__('emails.expiry.eyebrow')" tone="warn">{{ __('emails.expiry.title', ['date' => $date]) }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }} {{ $listing->free_renewal_used ? __('emails.expiry.text_paid') : __('emails.expiry.text_free') }}</x-email.text>
    <x-email.car :car="$car" />
    <x-email.button :href="route('listings.renew.show', $listing)">{{ $listing->free_renewal_used ? __('emails.expiry.renew_paid') : __('emails.expiry.renew') }}</x-email.button>
    <x-email.button :href="route('listings.sold.show', $listing)" plain>{{ __('emails.expiry.sold') }}</x-email.button>
    <x-email.button :href="route('listings.bump.show', $listing)" plain>{{ __('emails.expiry.bump') }}</x-email.button>
    <x-email.text muted>{{ __('emails.expiry.bump_note') }}</x-email.text>
@endsection
