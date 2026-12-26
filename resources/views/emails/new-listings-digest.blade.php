@extends('emails.layout')

@section('preheader', $cars->pluck('title')->take(3)->implode(', '))
@section('reason', __('emails.kinds.new-listings.why'))

@section('body')
    <x-email.title :eyebrow="__('emails.new_listings.eyebrow')">{{ trans_choice('emails.new_listings.title', $listings->count()) }}</x-email.title>
    <x-email.cars :cars="$cars" />
    @if($listings->count() > $cars->count())
        <x-email.text>{{ trans_choice('emails.new_listings.more', $listings->count() - $cars->count()) }}</x-email.text>
    @endif
    <x-email.button :href="route('listings.newest')">{{ __('emails.new_listings.cta') }}</x-email.button>
@endsection
