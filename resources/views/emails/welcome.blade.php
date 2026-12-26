@extends('emails.layout')

@section('preheader', __('emails.welcome.preheader'))

@section('body')
    <x-email.title>{{ __('emails.welcome.title', ['name' => $user->name]) }}</x-email.title>
    <x-email.text>{{ __('emails.welcome.text', ['app' => config('app.name')]) }}</x-email.text>
    @foreach(['search', 'favorite', 'sell'] as $step)
        <x-email.note><strong>{{ __('emails.welcome.'.$step.'_title') }}</strong><br>{{ __('emails.welcome.'.$step.'_text') }}</x-email.note>
    @endforeach
    <x-email.button :href="route('search')">{{ __('emails.welcome.cta') }}</x-email.button>
    <x-email.button :href="route('listings.create')" plain>{{ __('emails.welcome.cta_sell') }}</x-email.button>
@endsection
