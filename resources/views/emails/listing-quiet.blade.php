@extends('emails.layout')

@section('preheader', __('emails.quiet.preheader'))
@section('reason', __('emails.kinds.listing-tips.why'))

@section('body')
    <x-email.title :eyebrow="__('emails.quiet.eyebrow')">{{ __('emails.quiet.title') }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }} {{ __('emails.quiet.text') }}</x-email.text>
    <x-email.car :car="$car" />
    <x-email.button :href="route('listings.edit', $listing)">{{ __('emails.quiet.edit') }}</x-email.button>
    <x-email.button :href="route('listings.sold.show', $listing)" plain>{{ __('emails.quiet.sold') }}</x-email.button>
    <x-email.button :href="route('listings.quiet-keep', $listing)" plain>{{ __('emails.quiet.keep') }}</x-email.button>
@endsection
