@extends('emails.layout')

@section('preheader', __('emails.suspended.reason').': '.$reason)

@section('body')
    <x-email.title>{{ $companyName ? __('emails.suspended.title_company', ['company' => $companyName]) : __('emails.suspended.title') }}</x-email.title>
    <x-email.note tone="danger"><strong>{{ __('emails.suspended.reason') }}:</strong> {{ $reason }}</x-email.note>
    <x-email.text>{{ $companyName ? __('emails.suspended.text_company') : __('emails.suspended.text') }}</x-email.text>
    <x-email.text>{{ __('emails.suspended.object') }}</x-email.text>
@endsection
