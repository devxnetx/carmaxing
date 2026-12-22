@extends('layouts.admin')

@section('title', __('admin.nav_funnel'))

@section('content')
<div class="mx-auto w-full max-w-4xl">
    <h1 class="text-2xl font-bold">{{ __('admin.funnel_heading') }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.funnel_hint') }}</p>

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach([
            __('admin.funnel_searches') => $funnel['searches'],
            __('admin.funnel_views') => $funnel['listing_views'],
            __('admin.funnel_phones') => $funnel['phones'],
            __('admin.funnel_messages') => $funnel['messages'],
        ] as $label => $value)
            <div class="card p-4">
                <div class="text-xs text-[var(--color-text-muted)]">{{ $label }}</div>
                <div class="mt-1 text-2xl font-bold">{{ number_format($value) }}</div>
            </div>
        @endforeach
    </div>

    <div class="card mt-4 p-5 text-sm">
        <p>{{ __('admin.funnel_search_to_view', ['rate' => $funnel['view_rate']]) }}</p>
        <p class="mt-2">{{ __('admin.funnel_view_to_contact', ['rate' => $funnel['contact_rate'], 'count' => number_format($funnel['contacts'])]) }}</p>
        <p class="mt-2">{{ __('admin.funnel_boost', [
            'started' => number_format($funnel['boosts_started']),
            'paid' => number_format($funnel['boosts_paid']),
            'rate' => $funnel['pay_rate'],
        ]) }}</p>
        <p class="mt-4 text-[var(--color-text-muted)]">{{ __('admin.funnel_also', [
            'bids' => number_format($funnel['bids']),
            'accounts' => number_format($funnel['accounts']),
        ]) }}</p>
    </div>
</div>
@endsection
