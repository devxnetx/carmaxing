@extends('emails.layout')

@section('preheader', \Illuminate\Support\Str::limit($inquiryMessage, 90))

@section('body')
    <x-email.title :eyebrow="__('emails.inquiry.eyebrow')">{{ __('emails.inquiry.title', ['name' => $buyer->name]) }}</x-email.title>
    <x-email.typed>{{ $inquiryMessage }}</x-email.typed>
    <x-email.button :href="'mailto:'.$buyer->email.'?subject='.rawurlencode('Re: '.__('emails.inquiry.subject', ['vehicle' => $car['title']]))">{{ __('emails.inquiry.cta', ['name' => $buyer->name]) }}</x-email.button>
    <x-email.text muted :gap="22">{{ __('emails.inquiry.reply', ['name' => $buyer->name]) }}</x-email.text>
    <x-email.car :car="$car" />
    <x-email.facts :rows="[__('messages.email') => $buyer->email, __('emails.inquiry.ad_number') => $listing->displayAdNumber()]" />
    <x-email.button :href="$car['url']" plain>{{ __('emails.inquiry.view') }}</x-email.button>
@endsection
