@extends('emails.layout')

@section('preheader', __('emails.login_code.preheader'))
@section('reason', __('emails.footer.code', ['app' => config('app.name')]))

@section('body')
    <x-email.title>{{ __('emails.login_code.title') }}</x-email.title>
    <x-email.text>{{ __('emails.login_code.text') }}</x-email.text>
    <x-email.code>{{ $code }}</x-email.code>
    <x-email.text>{{ __('emails.login_code.expire') }}</x-email.text>
    <x-email.text muted>{{ __('emails.login_code.ignore', ['app' => config('app.name')]) }}</x-email.text>
@endsection
