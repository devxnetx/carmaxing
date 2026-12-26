@extends('layouts.app')

@section('title', $title)
@section('canonical', url()->current().($listings->currentPage() > 1 ? '?page='.$listings->currentPage() : ''))

@section('content')
<div class="mx-auto max-w-7xl px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ $title }}</h1>
    <p class="page-lead">{{ number_format($count) }} {{ __('messages.results') }}</p>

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
