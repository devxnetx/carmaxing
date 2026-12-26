@extends('emails.layout')

@section('preheader', $text)
@section('reason', __('emails.team.reason', ['app' => config('app.name')]))

@section('body')
    <x-email.title :eyebrow="__('emails.team.eyebrow')" tone="warn">{{ $title }}</x-email.title>
    <x-email.text :gap="22">{{ $text }}</x-email.text>
    @if($url)
        <x-email.button :href="$url">{{ __('emails.team.open') }}</x-email.button>
    @endif
@endsection
