@extends('emails.layout')

@section('preheader', $car['old_price'].' → '.$car['price'])
@section('reason', __('emails.kinds.favorites.why'))

@section('body')
    <x-email.title :eyebrow="__('emails.favorite_price.eyebrow')" :tone="$drop > 0 ? 'good' : 'brand'">{{ $drop > 0 ? __('emails.favorite_price.title_down', ['amount' => \App\Support\EmailCar::euros($drop)]) : __('emails.favorite_price.title_up') }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }} {{ __('emails.favorite_price.text') }}</x-email.text>
    <x-email.car :car="$car" />
    <x-email.button :href="$car['url']">{{ __('emails.favorite_price.cta') }}</x-email.button>
@endsection
