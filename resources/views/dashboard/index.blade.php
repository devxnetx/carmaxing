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
    @php $deskCompany = \App\Support\ActingProfile::company($user); @endphp
    @if($deskCompany)
        @php
            $deskOwns = \App\Support\ActingProfile::owns($user);
            $deskCanSwitch = \App\Support\ActingProfile::canSwitch($user);
            $deskCanTopUp = \App\Support\ActingProfile::canTopUp($user);
            $deskWallet = \App\Support\ActingProfile::principal($user) ?? $user;
            $deskCarCount = (int) $deskCompany->listings()->count();
        @endphp
        <x-company-profile-card :company="$deskCompany" :show-cover="false" :show-details="false" :linked="true" :car-count="$deskCarCount">
            <x-slot:actions>
                <div class="flex flex-col items-stretch gap-3 sm:items-end">
                    @if($deskOwns || $deskCanSwitch)
                        <div class="flex flex-wrap gap-2 sm:justify-end">
                            @if($deskOwns)
                                <a href="{{ route('company.edit') }}" class="btn-secondary">{{ __('messages.company_profile') }}</a>
                            @endif
                            @if($deskCanSwitch && ! $user->isCompany())
                                <form method="POST" action="{{ route('profile.switch') }}" style="margin:0">
                                    @csrf
                                    <input type="hidden" name="profile" value="personal">
                                    <button type="submit" class="btn-secondary" data-profile-action="personal">{{ __('messages.profile_personal') }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                    @unless($user->isAdmin())
                        <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                            <span class="text-sm font-semibold">{{ __('messages.balance') }}: {{ \App\Support\Money::euros((int) $deskWallet->wallet_balance_cents) }}</span>
                            @if($deskCanTopUp)
                                <a href="{{ route('wallet.show') }}" class="btn-primary">{{ __('messages.top_up') }}</a>
                            @endif
                        </div>
                    @endunless
                </div>
            </x-slot:actions>
        </x-company-profile-card>
    @else
        <div class="card px-4 py-5 sm:px-6">
            <div class="flex items-center gap-4">
                <div class="avatar-initials h-16 w-16 overflow-hidden text-xl">
                    @if($avatar = $user->avatarUrl())
                        <img src="{{ $avatar }}" alt="" class="h-full w-full object-cover" referrerpolicy="no-referrer">
                    @else
                        {{ $user->initials() }}
                    @endif
                </div>
                <div class="min-w-0">
                    <div class="truncate text-xl font-bold">{{ $user->name }}</div>
                    <div class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.private_seller') }}</div>
                </div>
                @if(\App\Support\ActingProfile::canUseWallet($user))
                    <div class="ml-auto flex flex-wrap items-center justify-end gap-3">
                        <span class="text-sm font-semibold">{{ __('messages.balance') }}: {{ \App\Support\Money::euros((int) $user->wallet_balance_cents) }}</span>
                        <a href="{{ route('wallet.show') }}" class="btn-primary">{{ __('messages.top_up') }}</a>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-4">
            <div class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.stats_views') }}</div>
            <div class="mt-1 text-[1.625rem] leading-tight font-extrabold">{{ number_format($totals['views']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.stats_favorites') }}</div>
            <div class="mt-1 text-[1.625rem] leading-tight font-extrabold">{{ number_format($totals['favorites']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.stats_inquiries') }}</div>
            <div class="mt-1 text-[1.625rem] leading-tight font-extrabold">{{ number_format($totals['inquiries']) }}</div>
        </div>
        <div class="card p-4">
            <div class="text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('messages.stats_phone_clicks') }}</div>
            <div class="mt-1 text-[1.625rem] leading-tight font-extrabold">{{ number_format($totals['phone_clicks']) }}</div>
        </div>
    </div>

    </div>

    @if($phoneListings)
        <div class="px-4 py-4 lg:hidden">
            <a href="{{ route('dashboard') }}" class="link-action mb-1">
                <x-icon name="chevron-left" class="h-4 w-4" />
                {{ __('messages.profile_nav') }}
            </a>
            <div class="mb-4 flex flex-wrap gap-2">
                <a href="{{ route('dashboard', ['section' => 'listings', 'tab' => 'active']) }}" class="tab-pill {{ ($tab ?? 'active') === 'active' ? 'is-on' : '' }}">
                    {{ __('messages.listings_tab_active') }}
                </a>
                <a href="{{ route('dashboard', ['section' => 'listings', 'tab' => 'archived']) }}" class="tab-pill {{ ($tab ?? 'active') === 'archived' ? 'is-on' : '' }}">
                    {{ __('messages.listings_tab_archived') }}
                </a>
            </div>
            <div class="space-y-3">
        @forelse($listingStats as $row)
            @php $listing = $row['listing']; $stats = $row['stats']; @endphp
            <div class="card p-4">
                <a href="{{ route('listings.show', $listing) }}" class="block text-base font-bold hover:text-brand-600">
                    {{ $listing->vehicleName() }}
                </a>
                @if($listing->ad_name)
                    <p class="text-sm text-[var(--color-text-muted)]">{{ $listing->ad_name }}</p>
                @endif
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-lg font-extrabold">
                        @if($listing->showsNegotiablePrice())
                            {{ __('messages.pricing_negotiable') }}
                        @else
                            {{ number_format($listing->price) }} €
                        @endif
                    </span>
                    @if($listing->for_parts)
                        <span class="pill-warn">{{ __('messages.search_scope_parts') }}</span>
                    @endif
                    @if($listing->isAuction())
                        <span class="pill-warn">{{ __('messages.auction_badge') }}</span>
                    @endif
                    <span class="pill-muted">{{ __('messages.listing_status_'.$listing->status->value) }}</span>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-2 text-[0.8125rem] text-[var(--color-text-muted)]">
                    <span>{{ __('messages.stats_views') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['views']) }}</strong></span>
                    <span>{{ __('messages.stats_favorites') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['favorites']) }}</strong></span>
                    <span>{{ __('messages.stats_inquiries') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['inquiries']) }}</strong></span>
                    <span>{{ __('messages.stats_phone_clicks') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['phone_clicks']) }}</strong></span>
                    <span class="col-span-2">{{ __('messages.stats_views') }}: {{ __('messages.stats_last_days', ['seven' => $stats['views_7'], 'thirty' => $stats['views_30']]) }}</span>
                    <span class="col-span-2">{{ __('messages.stats_phone_clicks') }}: {{ __('messages.stats_last_days', ['seven' => $stats['phone_7'], 'thirty' => $stats['phone_30']]) }}</span>
                    <span class="col-span-2">{{ __('messages.stats_inquiries') }}: {{ __('messages.stats_last_days', ['seven' => $stats['messages_7'], 'thirty' => $stats['messages_30']]) }}</span>
                </div>
                <div class="mt-4 flex flex-col gap-2 border-t border-[var(--color-border)] pt-3">
                    @include('dashboard.listing-life', ['listing' => $listing, 'stack' => true, 'bumpPrice' => $bumpPrice, 'renewalPrice' => $renewalPrice])
                    @include('dashboard.boost-button', ['listing' => $listing, 'stack' => true])
                    @if($listing->status->isInactive())
                        <form method="POST" action="{{ route('listings.unarchive', $listing) }}">
                            @csrf
                            @include('listings.vin-confirm')
                            <button type="submit" class="btn-secondary w-full">
                                <x-icon name="arrow-up" class="h-4 w-4" />
                                {{ __('messages.unarchive') }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('listings.edit', $listing) }}" class="btn-secondary w-full">
                            <x-icon name="pencil" class="h-4 w-4" />
                            {{ __('messages.edit') }}
                        </a>
                        <form method="POST" action="{{ route('listings.sold', $listing) }}">
                            @csrf
                            {{-- @include('listings.auction-cancel-reason') --}}
                            <button type="submit" class="btn-secondary w-full">
                                <x-icon name="sold" class="h-4 w-4" />
                                {{ __('messages.mark_sold') }}
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('listings.show', $listing) }}" class="btn-secondary w-full">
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
        @php
            $deskFilters = [
                'active' => __('messages.dashboard_filter_active'),
                'sold' => __('messages.dashboard_filter_sold'),
                'auction' => __('messages.dashboard_filter_auctions'),
                'negotiable' => __('messages.pricing_negotiable'),
            ];
            $deskCurrent = $desktopFilter ?? ((($tab ?? 'active') === 'archived') ? 'sold' : 'active');
        @endphp
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach($deskFilters as $key => $label)
                <a href="{{ route('dashboard', ['filter' => $key]) }}" class="tab-pill {{ $deskCurrent === $key ? 'is-on' : '' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <div class="desk-car-list">
            @forelse($desktopStats as $row)
                @php
                    $listing = $row['listing'];
                    $stats = $row['stats'];
                    $photo = $listing->images->first();
                @endphp
                <article class="card desk-car">
                    <a href="{{ route('listings.show', $listing) }}" class="desk-car-body">
                        <div class="desk-car-photo">
                            @if($photo)
                                <x-listing-image :image="$photo" size="medium" :alt="$listing->composeDisplayTitle()" class="h-full w-full object-cover" :width="480" :height="360" />
                            @else
                                <span class="desk-car-photo-empty">{{ __('messages.no_photo') }}</span>
                            @endif
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-[1.0625rem] font-bold leading-snug">{{ $listing->vehicleName() }}</h2>
                            @if($listing->ad_name)
                                <p class="mt-0.5 text-sm text-[var(--color-text-muted)]">{{ $listing->ad_name }}</p>
                            @endif
                            <div class="mt-1 text-lg font-extrabold">
                                @if($listing->showsNegotiablePrice())
                                    {{ __('messages.pricing_negotiable') }}
                                @else
                                    {{ number_format($listing->price) }} €
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ \App\Support\ListingPresenter::specLine($listing) }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                @if($listing->for_parts)
                                    <span class="pill-warn">{{ __('messages.search_scope_parts') }}</span>
                                @endif
                                @if($listing->isAuction())
                                    <span class="pill-warn">{{ __('messages.auction_badge') }}</span>
                                @endif
                                <span class="pill-muted">{{ __('messages.listing_status_'.$listing->status->value) }}</span>
                            </div>
                            <div class="mt-2 space-y-0.5 text-[0.8125rem] text-[var(--color-text-muted)]">
                                <div>{{ __('messages.stats_views') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['views']) }}</strong> · {{ __('messages.stats_last_days', ['seven' => $stats['views_7'], 'thirty' => $stats['views_30']]) }}</div>
                                <div>{{ __('messages.stats_favorites') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['favorites']) }}</strong></div>
                                <div>{{ __('messages.stats_inquiries') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['inquiries']) }}</strong> · {{ __('messages.stats_last_days', ['seven' => $stats['messages_7'], 'thirty' => $stats['messages_30']]) }}</div>
                                <div>{{ __('messages.stats_phone_clicks') }}: <strong class="text-[var(--color-text)]">{{ number_format($stats['phone_clicks']) }}</strong> · {{ __('messages.stats_last_days', ['seven' => $stats['phone_7'], 'thirty' => $stats['phone_30']]) }}</div>
                            </div>
                        </div>
                    </a>
                    <div class="desk-car-menu">
                        @include('dashboard.listing-life', ['listing' => $listing, 'menu' => true, 'bumpPrice' => $bumpPrice, 'renewalPrice' => $renewalPrice])
                        @include('dashboard.boost-button', ['listing' => $listing, 'menu' => true])
                        @if($listing->status->isInactive())
                            <form method="POST" action="{{ route('listings.unarchive', $listing) }}">
                                @csrf
                                @include('listings.vin-confirm')
                                <button type="submit" class="desk-car-menu-link">
                                    <x-icon name="arrow-up" class="h-4 w-4" />
                                    {{ __('messages.unarchive') }}
                                </button>
                            </form>
                        @else
                            <a href="{{ route('listings.edit', $listing) }}" class="desk-car-menu-link">
                                <x-icon name="pencil" class="h-4 w-4" />
                                {{ __('messages.edit') }}
                            </a>
                            <form method="POST" action="{{ route('listings.sold', $listing) }}">
                                @csrf
                                {{-- @include('listings.auction-cancel-reason') --}}
                                <button type="submit" class="desk-car-menu-link">
                                    <x-icon name="sold" class="h-4 w-4" />
                                    {{ __('messages.mark_sold') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="card p-8 text-center text-[var(--color-text-muted)]">{{ __('messages.no_listings_yet') }}</div>
            @endforelse
        </div>
    </div>
    <style>
        .desk-car-list { display: flex; flex-direction: column; gap: 0.75rem; }
        .desk-car { display: flex; align-items: stretch; overflow: hidden; }
        .desk-car-body { display: flex; min-width: 0; flex: 1; gap: 1rem; padding: 1rem; color: inherit; text-decoration: none; }
        .desk-car-body:hover h2 { color: var(--color-link); }
        .desk-car-photo { position: relative; display: flex; width: 17.5rem; min-height: 11.5rem; flex-shrink: 0; align-self: stretch; align-items: center; justify-content: center; overflow: hidden; border-radius: 0.5rem; background: var(--color-surface-3); }
        .desk-car-photo img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .desk-car-photo-empty { padding: 0.5rem; text-align: center; font-size: 0.8125rem; color: var(--color-text-muted); }
        .desk-car-menu { display: flex; width: 13.75rem; flex-shrink: 0; flex-direction: column; border-left: 1px solid var(--color-border); }
        .desk-car-menu form { display: flex; margin: 0; }
        .desk-car-menu-link { display: flex; width: 100%; align-items: center; gap: 0.5rem; padding: 0.7rem 0.85rem; border-width: 0; border-style: solid; border-color: var(--color-border); background: transparent; color: var(--color-text); font-size: 0.875rem; font-weight: 600; line-height: 1.25; text-align: left; text-decoration: none; cursor: pointer; }
        .desk-car-menu-link.text-brand-600 { color: var(--color-link); }
        .desk-car-menu-link:hover { background: var(--color-surface-3); }
        .desk-car-menu-note { padding: 0.7rem 0.85rem; font-size: 0.8125rem; line-height: 1.35; color: var(--color-text-muted); }
        .desk-car-menu > * + * { border-top: 1px solid var(--color-border); }
    </style>

    @if(\App\Support\ActingProfile::canSpend($user))
    <div
        x-show="boostOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center"
        @click.self="boostOpen = false"
        @keydown.escape.window="boostOpen = false"
    >
        <div class="card max-h-[85vh] w-full max-w-lg overflow-y-auto p-5" role="dialog" aria-modal="true" aria-labelledby="boost-title">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="boost-title" class="section-title">{{ __('messages.boost_this_ad') }}</h2>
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
                                <span class="mt-1 block text-[0.8125rem] text-[var(--color-text-muted)]">{{ trans_choice('messages.boost_days', $plan->duration_days) }}</span>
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