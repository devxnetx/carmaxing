@extends('emails.layout')

@section('preheader', $text)

@section('body')
    <x-email.title :eyebrow="__('emails.auction.eyebrow')" :tone="$tone">{{ $title }}</x-email.title>
    <x-email.text>{{ __('emails.greeting', ['name' => $user->name]) }} {{ $text }}</x-email.text>
    @if($reason !== '')
        <x-email.note><strong>{{ __('emails.auction.reason') }}:</strong> {{ $reason }}</x-email.note>
    @endif
    <x-email.car :car="$car" />
    <x-email.button :href="$car['url']">{{ $cta }}</x-email.button>
    @if($note !== '')
        <x-email.text muted>{{ $note }}</x-email.text>
    @endif
@endsection
