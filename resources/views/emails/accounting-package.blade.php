@extends('emails.layout')

@section('preheader', $subjectLine)
@section('reason', __('emails.team.reason_accountant', ['app' => config('app.name')]))

@section('body')
    <x-email.title :eyebrow="__('emails.team.package_eyebrow')">{{ __('emails.team.package_title') }}</x-email.title>
    <x-email.typed>{{ $bodyText }}</x-email.typed>
    @if($downloadUrl)
        <x-email.text>{{ __('emails.team.package_large') }}</x-email.text>
        <x-email.button :href="$downloadUrl">{{ __('emails.team.package_download') }}</x-email.button>
    @endif
@endsection
