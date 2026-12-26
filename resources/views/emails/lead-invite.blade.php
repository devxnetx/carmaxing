@extends('emails.layout')

@section('preheader', __('emails.lead.preheader'))
@section('reason', __('emails.lead.reason'))
@section('no_settings', '1')

@section('body')
    <x-email.title>{{ __('emails.lead.title', ['app' => config('app.name')]) }}</x-email.title>
    <x-email.text>{{ __('emails.lead.hello', ['name' => $lead->name]) }}</x-email.text>
    <x-email.text>{{ __('emails.lead.text', ['app' => config('app.name')]) }}</x-email.text>
    <ul style="margin:0 0 22px;padding-left:22px;font-size:16px;line-height:1.6;color:#0b1220;">
        @foreach([1, 2, 3] as $point)
            <li style="margin-bottom:6px;">{{ __('emails.lead.point_'.$point) }}</li>
        @endforeach
    </ul>
    <x-email.button :href="route('login')">{{ __('emails.lead.cta') }}</x-email.button>
    <x-email.text muted>{{ __('emails.lead.reply') }}</x-email.text>
@endsection
