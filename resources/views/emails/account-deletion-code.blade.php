@extends('emails.layout')

@section('preheader', __('emails.delete_code.preheader'))

@section('body')
    <x-email.title tone="danger">{{ __('emails.delete_code.title') }}</x-email.title>
    <x-email.text>{{ __('emails.delete_code.text') }}</x-email.text>
    <x-email.code>{{ $code }}</x-email.code>
    <x-email.text>{{ __('emails.delete_code.expire') }}</x-email.text>
    <x-email.note tone="warn">{{ __('emails.delete_code.ignore') }}</x-email.note>
@endsection
