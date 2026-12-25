@extends('layouts.app')

@php
    $name = $lot->vehicleName();
    $photos = array_slice($lot->imageUrls('large'), 0, 12);
    $time = $open ? $lot->auctionTimeLabel() : null;
    $range = $lot->estimated_min_usd && $lot->estimated_max_usd && $lot->estimated_min_usd !== $lot->estimated_max_usd;
    $facts = array_filter([
        __('messages.year') => $lot->year,
        __('messages.mileage') => $lot->odometer_km
            ? number_format($lot->odometer_km).' '.__('messages.km')
            : ($lot->odometer ? number_format($lot->odometer).' mi' : null),
        __('messages.us_auction_damage') => $lot->primary_damage,
        __('messages.us_auction_start') => $lot->start_code,
        __('messages.location') => $lot->location,
        __('messages.vin') => $lot->vin,
        __('messages.us_auction_lot') => $lot->external_lot,
    ], filled(...));
@endphp

@section('title', $name.' — '.__('messages.search_scope_imports'))
@section('canonical', route('us-auctions.show', $lot))

@unless($open)
    @push('meta')
        <meta name="robots" content="noindex">
    @endpush
@endunless

@section('content')
<div class="mx-auto max-w-5xl px-4 py-5 lg:py-8">
    <a href="{{ route('search.imports') }}" class="text-sm text-brand-600 hover:underline">{{ __('messages.us_auction_all') }}</a>
    <h1 class="page-title mt-2">{{ $name }}</h1>

    @unless($open)
        <div class="card mt-4 border-[var(--color-danger)] p-4" role="status">
            <p class="font-semibold">{{ $lot->hasEnded() ? __('messages.auction_ended_label') : __('messages.us_auction_gone') }}</p>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.us_auction_ended_hint') }}</p>
        </div>
    @endunless

    <div class="mt-4 grid gap-5 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse($photos as $photo)
                @if($loop->first)
                    <img src="{{ $photo }}" alt="{{ $name }}" class="card aspect-[4/3] w-full object-cover" referrerpolicy="no-referrer">
                    @if(count($photos) > 1)<div class="grid grid-cols-3 gap-3">@endif
                @else
                    <img src="{{ $photo }}" alt="" class="card aspect-[4/3] w-full object-cover" loading="lazy" referrerpolicy="no-referrer">
                @endif
                @if($loop->last && count($photos) > 1)</div>@endif
            @empty
                <div class="card flex aspect-[4/3] items-center justify-center text-sm text-[var(--color-text-muted)]">{{ __('messages.no_photo') }}</div>
            @endforelse
        </div>

        <div class="card self-start p-4">
            @if($lot->estimated_min_usd || $lot->estimated_max_usd)
                <div class="text-2xl font-extrabold">
                    ${{ number_format($lot->estimated_min_usd ?: $lot->estimated_max_usd) }}@if($range)–${{ number_format($lot->estimated_max_usd) }}@endif
                </div>
                <div class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.estimated_value') }}</div>
            @endif
            @if($time)
                <p class="mt-3 font-semibold text-brand-600">{{ $time }}</p>
            @endif
            <dl class="mt-3 divide-y divide-[var(--color-border)] text-sm">
                @foreach($facts as $label => $value)
                    <div class="flex justify-between gap-4 py-2">
                        <dt class="text-[var(--color-text-muted)]">{{ $label }}</dt>
                        <dd class="break-all text-right font-medium">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            @if($open)
                <a href="{{ $lot->detailUrl() }}" target="_blank" rel="noopener noreferrer nofollow" class="btn-primary mt-4 w-full">{{ __('messages.us_auction_open') }}</a>
            @endif
        </div>
    </div>

    @if($similar->isNotEmpty())
        <h2 class="section-title mt-8">{{ __('messages.similar') }}</h2>
        <div class="listing-cards-grid mt-4">
            @foreach($similar as $other)
                <x-auction-lot-grid-card :lot="$other" />
            @endforeach
        </div>
    @elseif(! $open)
        <a href="{{ route('search.imports') }}" class="btn-secondary mt-6">{{ __('messages.us_auction_all') }}</a>
    @endif
</div>
@endsection
