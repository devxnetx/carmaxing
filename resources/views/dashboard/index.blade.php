@extends('layouts.app')

@section('title', __('messages.dashboard'))

@section('content')
@php
    $phoneListings = request()->has('tab') || request()->query('section') === 'listings' || (bool) ($openBoost ?? null);
    $unread = app(\App\Services\ListingChat::class)->unreadCount($user);
    $showTenders = app(\App\Services\PlatformSettings::class)->tendersEnabled();
@endphp
<div class="profile-page mx-auto max-w-7xl" x-data="{ boostOpen: @js((bool) ($openBoost ?? null)), boostAction: @js($openBoost ? route('listings.promote', $openBoost) : '') }">
    @unless($phoneListings)
        <x-profile-phone :user="$user" :unread="$unread" :tenders="$showTenders" />
    @endunless

    <div class="hidden px-4 py-8 lg:block">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ __('messages.my_listings') }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.dashboard_subtitle') }}</p>
        </div>
        <a href="{{ route('listings.create') }}" class="btn-primary w-full sm:w-auto">{{ __('messages.new_listing') }}</a>
    </div>

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-4">
            <div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_views') }}</div>
            <div class="mt-1 text-2xl font-bold text-brand-600">{{ number_format($totals['views']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_favorites') }}</div>
            <div class="mt-1 text-2xl font-bold text-brand-600">{{ number_format($totals['favorites']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_inquiries') }}</div>
            <div class="mt-1 text-2xl font-bold text-brand-600">{{ number_format($totals['inquiries']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_phone_clicks') }}</div>
            <div class="mt-1 text-2xl font-bold text-brand-600">{{ number_format($totals['phone_clicks']) }}</div>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap gap-2">
        <a href="{{ route('dashboard', ['tab' => 'active']) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ ($tab ?? 'active') === 'active' ? 'bg-brand-600 text-white' : 'border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-text-muted)] hover:bg-[var(--color-surface-3)]' }}">
            {{ __('messages.listings_tab_active') }}
        </a>
        <a href="{{ route('dashboard', ['tab' => 'archived']) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ ($tab ?? 'active') === 'archived' ? 'bg-brand-600 text-white' : 'border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-text-muted)] hover:bg-[var(--color-surface-3)]' }}">
            {{ __('messages.listings_tab_archived') }}
        </a>
    </div>

    <div class="mt-6 grid gap-3 sm:grid-cols-4">
        <a href="{{ route('listings.create') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
            <x-icon name="plus" class="h-5 w-5 text-brand-600" />
            <span class="text-sm font-medium">{{ __('messages.new_listing') }}</span>
        </a>
        <a href="{{ route('favorites.index') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
            <x-icon name="heart" class="h-5 w-5 text-brand-600" />
            <span class="text-sm font-medium">{{ __('messages.my_favorites') }}</span>
        </a>
        @unless(\App\Support\ActingProfile::companyMenu($user))
            <a href="{{ route('saved-searches.index') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
                <x-icon name="bell" class="h-5 w-5 text-brand-600" />
                <span class="text-sm font-medium">{{ __('messages.saved_searches') }}</span>
            </a>
            <a href="{{ route('subscriptions.index') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
                <x-icon name="bell" class="h-5 w-5 text-brand-600" />
                <span class="text-sm font-medium">{{ __('messages.subscriptions') }}</span>
            </a>
            <a href="{{ route('search-history.index') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
                <x-icon name="clock" class="h-5 w-5 text-brand-600" />
                <span class="text-sm font-medium">{{ __('messages.search_history') }}</span>
            </a>
        @endunless
        <a href="{{ route('settings') }}" class="card flex items-center gap-3 p-4 transition hover:shadow-md">
            <x-icon name="cog" class="h-5 w-5 text-brand-600" />
            <span class="text-sm font-medium">{{ __('messages.settings') }}</span>
        </a>
    </div>

    @if($deskCompany = \App\Support\ActingProfile::company($user))
        <div class="card mt-6 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-brand-600 text-sm font-bold text-white">
                    @if($deskCompany->logoUrl())
                        <img src="{{ $deskCompany->logoUrl() }}" alt="" class="h-full w-full object-cover">
                    @else
                        {{ strtoupper(substr($deskCompany->name, 0, 2)) }}
                    @endif
                </div>
                <div>
                    <span class="font-medium">{{ $deskCompany->name }}</span>
                    <a href="{{ route('company.show', $deskCompany) }}" class="ml-2 text-sm text-brand-600 hover:underline">{{ __('messages.public_dealer_page') }} →</a>
                </div>
            </div>
            @if(\App\Support\ActingProfile::owns($user))
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('company.staff') }}" class="btn-secondary text-sm">{{ __('messages.staff') }}</a>
                    <a href="{{ route('company.edit') }}" class="btn-secondary text-sm">{{ __('messages.company_profile') }}</a>
                </div>
            @endif
        </div>
    @endif
    </div>

    @if($phoneListings)
        <div class="px-4 py-4 lg:hidden">
            <a href="{{ route('dashboard') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-bold text-brand-600">
                <x-icon name="chevron-left" class="h-4 w-4" />
                {{ __('messages.profile_nav') }}
            </a>
            <div class="mb-4 flex flex-wrap gap-2">
                <a href="{{ route('dashboard', ['section' => 'listings', 'tab' => 'active']) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ ($tab ?? 'active') === 'active' ? 'bg-brand-600 text-white' : 'border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-text-muted)]' }}">
                    {{ __('messages.listings_tab_active') }}
                </a>
                <a href="{{ route('dashboard', ['section' => 'listings', 'tab' => 'archived']) }}" class="rounded-lg px-4 py-2 text-sm font-medium {{ ($tab ?? 'active') === 'archived' ? 'bg-brand-600 text-white' : 'border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-text-muted)]' }}">
                    {{ __('messages.listings_tab_archived') }}
                </a>
            </div>
            <div class="space-y-3">
        @forelse($listingStats as $row)
            @php $listing = $row['listing']; $stats = $row['stats']; @endphp
            <div class="card p-4">
                <a href="{{ route('listings.show', $listing) }}" class="font-medium hover:text-brand-600">
                    {{ $listing->vehicleName() }}
                </a>
                @if($listing->ad_name)
                    <p class="text-sm text-[var(--color-text-muted)]">{{ $listing->ad_name }}</p>
                @endif
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="font-semibold text-brand-600">
                        @if($listing->showsNegotiablePrice())
                            {{ __('messages.pricing_negotiable') }}
                        @else
                            {{ number_format($listing->price) }} €
                        @endif
                    </span>
                    @if($listing->isAuction())
                        <span class="badge bg-amber-100 text-amber-800">{{ __('messages.auction_badge') }}</span>
                    @endif
                    <span class="badge bg-[var(--color-surface-3)]">{{ $listing->status->value }}</span>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-[var(--color-text-muted)]">
                    <span>{{ __('messages.stats_views') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['views']) }}</strong></span>
                    <span>{{ __('messages.stats_favorites') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['favorites']) }}</strong></span>
                    <span>{{ __('messages.stats_inquiries') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['inquiries']) }}</strong></span>
                    <span>{{ __('messages.stats_phone_clicks') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['phone_clicks']) }}</strong></span>
                    <span class="col-span-2">{{ __('messages.stats_views') }} {{ __('messages.stats_last_days', ['seven' => $stats['views_7'], 'thirty' => $stats['views_30']]) }}</span>
                    <span class="col-span-2">{{ __('messages.stats_phone_clicks') }} {{ __('messages.stats_last_days', ['seven' => $stats['phone_7'], 'thirty' => $stats['phone_30']]) }}</span>
                    <span class="col-span-2">{{ __('messages.stats_inquiries') }} {{ __('messages.stats_last_days', ['seven' => $stats['messages_7'], 'thirty' => $stats['messages_30']]) }}</span>
                </div>
                <div class="mt-4 flex flex-col gap-2 border-t border-[var(--color-border)] pt-3">
                    @include('dashboard.listing-life', ['listing' => $listing, 'stack' => true, 'bumpPrice' => $bumpPrice, 'renewalPrice' => $renewalPrice])
                    @include('dashboard.boost-button', ['listing' => $listing, 'stack' => true])
                    @if($listing->status->isInactive())
                        <form method="POST" action="{{ route('listings.unarchive', $listing) }}">
                            @csrf
                            <button type="submit" class="btn-secondary w-full justify-start">
                                <x-icon name="arrow-up" class="h-4 w-4" />
                                {{ __('messages.unarchive') }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('listings.edit', $listing) }}" class="btn-secondary w-full justify-start">
                            <x-icon name="pencil" class="h-4 w-4" />
                            {{ __('messages.edit') }}
                        </a>
                        <form method="POST" action="{{ route('listings.sold', $listing) }}">
                            @csrf
                            <button type="submit" class="btn-secondary w-full justify-start">
                                {{ __('messages.mark_sold') }}
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('listings.show', $listing) }}" class="btn-secondary w-full justify-start">
                        <x-icon name="eye" class="h-4 w-4" />
                        {{ __('messages.view') }}
                    </a>
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-[var(--color-text-muted)]">{{ __('messages.no_listings_yet') }}</div>
        @endforelse
            </div>
        </div>
    @endif

    <div class="hidden px-4 pb-8 lg:block">
    <div class="overflow-hidden rounded-xl border border-[var(--color-border)]">
        <table class="w-full text-sm">
            <thead class="bg-[var(--color-surface-3)]">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('messages.model') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.price_from') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.stats_views') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.stats_favorites') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.stats_inquiries') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.stats_phone_clicks') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('messages.status') }}</th>
                    <th class="px-4 py-3 text-right"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-border)]">
                @forelse($listingStats as $row)
                    @php $listing = $row['listing']; $stats = $row['stats']; @endphp
                    <tr class="bg-[var(--color-surface)]">
                        <td class="px-4 py-3">
                            <a href="{{ route('listings.show', $listing) }}" class="font-medium hover:text-brand-600">
                                {{ $listing->vehicleName() }}@if($listing->ad_name)<span class="font-normal text-[var(--color-text-muted)]"> — {{ $listing->ad_name }}</span>@endif
                            </a>
                            <div class="text-xs text-[var(--color-text-muted)]">{{ $listing->brand->name }} · {{ $listing->year }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if($listing->showsNegotiablePrice())
                                {{ __('messages.pricing_negotiable') }}
                            @else
                                {{ number_format($listing->price) }} €
                            @endif
                            @if($listing->isAuction())
                                <span class="ml-1 text-xs text-amber-700">{{ __('messages.auction_badge') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ number_format($stats['views']) }}<div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_last_days', ['seven' => $stats['views_7'], 'thirty' => $stats['views_30']]) }}</div></td>
                        <td class="px-4 py-3">{{ number_format($stats['favorites']) }}</td>
                        <td class="px-4 py-3">{{ number_format($stats['inquiries']) }}<div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_last_days', ['seven' => $stats['messages_7'], 'thirty' => $stats['messages_30']]) }}</div></td>
                        <td class="px-4 py-3">{{ number_format($stats['phone_clicks']) }}<div class="text-xs text-[var(--color-text-muted)]">{{ __('messages.stats_last_days', ['seven' => $stats['phone_7'], 'thirty' => $stats['phone_30']]) }}</div></td>
                        <td class="px-4 py-3">
                            <span class="badge bg-[var(--color-surface-3)]">{{ $listing->status->value }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                @include('dashboard.listing-life', ['listing' => $listing, 'bumpPrice' => $bumpPrice, 'renewalPrice' => $renewalPrice])
                                @include('dashboard.boost-button', ['listing' => $listing])
                                @if($listing->status->isInactive())
                                    <form method="POST" action="{{ route('listings.unarchive', $listing) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-1.5 text-xs font-semibold hover:bg-[var(--color-surface-3)]">
                                            <x-icon name="arrow-up" class="h-4 w-4" />
                                            {{ __('messages.unarchive') }}
                                        </button>
                                    </form>
                                @else
                                    <a href="{{ route('listings.edit', $listing) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-1.5 text-xs font-semibold hover:bg-[var(--color-surface-3)]">
                                        <x-icon name="pencil" class="h-4 w-4" />
                                        {{ __('messages.edit') }}
                                    </a>
                                    <form method="POST" action="{{ route('listings.sold', $listing) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-1.5 text-xs font-semibold hover:bg-[var(--color-surface-3)]">
                                            {{ __('messages.mark_sold') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-[var(--color-text-muted)]">{{ __('messages.no_listings_yet') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>

    @if(\App\Support\ActingProfile::companyMenu($user))
    <div
        x-show="boostOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center"
        @click.self="boostOpen = false"
        @keydown.escape.window="boostOpen = false"
    >
        <div class="card max-h-[85vh] w-full max-w-lg overflow-y-auto border border-[var(--color-border)] p-5" role="dialog" aria-modal="true" aria-labelledby="boost-title">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="boost-title" class="text-lg font-bold">{{ __('messages.boost_this_ad') }}</h2>
                    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.boost_choose_hint') }}</p>
                </div>
                <button type="button" class="text-sm text-[var(--color-text-muted)]" @click="boostOpen = false">{{ __('messages.close') }}</button>
            </div>

            @if($promotionPlans->isEmpty())
                <p class="mt-6 text-sm text-[var(--color-text-muted)]">{{ __('messages.boost_empty') }}</p>
            @else
                <div class="mt-5 space-y-3">
                    @foreach($promotionPlans as $plan)
                        <form method="POST" :action="boostAction">
                            @csrf
                            <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                            <button type="submit" class="w-full rounded-xl border p-4 text-left transition hover:bg-[var(--color-surface-3)]" style="border-color: {{ $plan->safeBorderColor() }}">
                                <span class="flex items-center justify-between gap-3">
                                    <span class="font-semibold">{{ $plan->name }}</span>
                                    <span class="shrink-0 text-sm font-semibold text-brand-600">{{ $plan->priceLabel() }}</span>
                                </span>
                                <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('messages.boost_days', ['days' => $plan->duration_days]) }}</span>
                                @if($plan->description)
                                    <span class="mt-2 block text-sm text-[var(--color-text)]">{{ $plan->description }}</span>
                                @endif
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
    @endif
</div>
@endsection