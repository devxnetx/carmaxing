@extends('emails.layout')

@section('preheader', \Illuminate\Support\Str::limit($contactMessage->message, 90))
@section('reason', __('emails.team.reason', ['app' => config('app.name')]))

@section('body')
    <x-email.title :eyebrow="__('emails.contact.eyebrow')">{{ __('emails.contact.title', ['name' => $contactMessage->name]) }}</x-email.title>
    <x-email.facts :rows="[
        __('messages.email') => $contactMessage->email,
        __('pages.contact.subject') => $contactMessage->subject,
        __('emails.contact.received') => \App\Support\EmailCar::time($contactMessage->created_at),
        __('emails.contact.language') => strtoupper((string) $contactMessage->locale),
    ]" />
    <x-email.typed>{{ $contactMessage->message }}</x-email.typed>
    <x-email.text muted>{{ __('emails.contact.reply', ['name' => $contactMessage->name]) }}</x-email.text>
@endsection
