@extends('emails.layout')

@section('preheader', $cars->merge($auctions)->pluck('title')->take(3)->implode(', '))
@section('reason', __('emails.kinds.search.why'))

@section('body')
    @if($newMatches > 0)
        <x-email.title :eyebrow="__('emails.saved_search.eyebrow')">{{ trans_choice('emails.saved_search.title', $newMatches) }}</x-email.title>
        <x-email.text>{{ trans_choice('emails.saved_search.total', $totalMatches, ['name' => $savedSearch->name, 'total' => $totalMatches]) }}</x-email.text>
        <x-email.cars :cars="$cars" />
        @if($newMatches > $cars->count())
            <x-email.text>{{ trans_choice('emails.saved_search.more', $newMatches - $cars->count()) }}</x-email.text>
        @endif
    @endif
    @if($auctions->isNotEmpty())
        <x-email.title :eyebrow="$newMatches > 0 ? null : __('emails.saved_search.eyebrow')" tone="warn">{{ __('emails.saved_search.title_auctions') }}</x-email.title>
        <x-email.cars :cars="$auctions" />
    @endif
    <x-email.button :href="$searchUrl">{{ __('emails.saved_search.cta') }}</x-email.button>
@endsection
