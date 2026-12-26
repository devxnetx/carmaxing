@extends('emails.layout')

@section('preheader', __('emails.staff_invite.preheader'))
@section('reason', __('emails.staff_invite.reason', ['company' => $company->name]))

@section('body')
    <x-email.title>{{ __('emails.staff_invite.title', ['company' => $company->name]) }}</x-email.title>
    <x-email.text :gap="22">{{ __('emails.staff_invite.text') }}</x-email.text>
    <x-email.button :href="route('login')">{{ __('emails.staff_invite.cta') }}</x-email.button>
@endsection
