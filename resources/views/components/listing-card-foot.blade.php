@props(['listing'])

@php
    $postedAt = $listing->published_at ?? $listing->created_at;
@endphp

<div {{ $attributes->class(['listing-card-foot']) }}>
    <span title="{{ $listing->locationLabel() }}">{{ $listing->locationLabel() ?: '—' }}</span>
    @if($listing->isAuction())
        <x-auction-countdown :listing="$listing" size="card" />
    @elseif($postedAt)
        <time datetime="{{ $postedAt->toIso8601String() }}" title="{{ __('messages.listing_posted_ago', ['time' => $postedAt->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i')]) }}">{{ $postedAt->copy()->locale(app()->getLocale())->diffForHumans() }}</time>
    @endif
</div>
