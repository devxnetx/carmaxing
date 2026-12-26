@extends('emails.layout')

@section('preheader', $cars->pluck('title')->take(3)->implode(', '))
@section('reason', __('emails.kinds.price-digest.why'))

@section('body')
    <x-email.title :eyebrow="__('emails.price_digest.eyebrow')">{{ trans_choice('emails.price_digest.title', $changes->count()) }}</x-email.title>
    <x-email.cars :cars="$cars" />
    @if($changes->count() > $cars->count())
        <x-email.text>{{ trans_choice('emails.price_digest.more', $changes->count() - $cars->count()) }}</x-email.text>
    @endif
    <x-email.button :href="route('search')">{{ __('emails.price_digest.cta') }}</x-email.button>
@endsection
