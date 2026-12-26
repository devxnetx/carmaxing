@extends('emails.layout')

@section('preheader', $car['title'])
@section('reason', __('emails.kinds.favorites.why'))

@section('body')
    <x-email.title :eyebrow="__('emails.favorite_gone.eyebrow')">{{ __('emails.favorite_gone.title') }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }} {{ __('emails.favorite_gone.text') }}</x-email.text>
    <x-email.car :car="$car" />
    <x-email.button :href="$similarUrl">{{ __('emails.favorite_gone.cta') }}</x-email.button>
    <x-email.button :href="$car['url']" plain>{{ __('emails.favorite_gone.view') }}</x-email.button>
@endsection
