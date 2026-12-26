@extends('emails.layout')

@section('preheader', __('emails.invoice.attached'))

@section('body')
    <x-email.title :eyebrow="__('emails.invoice.eyebrow')">{{ $headline }}</x-email.title>
    <x-email.text>{{ __('emails.invoice.attached') }}</x-email.text>
    <x-email.button :href="route('payments.index')">{{ __('emails.invoice.cta') }}</x-email.button>
    @if ($withdrawUrl)
        <x-email.text muted>{{ __('emails.invoice.withdraw', ['date' => $withdrawUntil]) }}
            <a href="{{ $withdrawUrl }}" style="color:#1d4ed8;">{{ __('emails.invoice.withdraw_cta') }}</a></x-email.text>
    @endif
@endsection
