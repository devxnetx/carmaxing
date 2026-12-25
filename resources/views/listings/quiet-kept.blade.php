@extends('layouts.app')

@section('title', __('messages.quiet_kept_title'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ __('messages.quiet_kept_title') }}</h1>
    <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.quiet_kept_body', ['vehicle' => $listing->composeDisplayTitle()]) }}</p>
    <a href="{{ route('listings.show', $listing) }}" class="btn-primary mt-6 inline-flex">{{ __('messages.view_listing') }}</a>
</div>
@endsection
