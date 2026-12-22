@extends('layouts.app')

@section('title', $title)
@section('canonical', url()->current())

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8">
    <h1 class="text-2xl font-bold">{{ $title }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ number_format($count) }} {{ __('messages.results') }}</p>

    @if($listings->isEmpty())
        <p class="mt-6 text-sm text-[var(--color-text-muted)]">{{ __('messages.no_results') }}</p>
    @else
        <div class="listing-cards-grid mt-6">
            <x-listing-card-loop :listings="$listings" :favorited-ids="$favoritedIds" />
        </div>
        <div class="mt-6">{{ $listings->links() }}</div>
    @endif
</div>
@endsection
