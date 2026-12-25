@props(['user'])

@php
    $acting = \App\Support\ActingProfile::company($user);
    $companyMenu = \App\Support\ActingProfile::companyMenu($user);
    $owns = \App\Support\ActingProfile::owns($user);
    $canSwitch = \App\Support\ActingProfile::canSwitch($user);
    $canTopUp = \App\Support\ActingProfile::canTopUp($user);
    $canUseWallet = \App\Support\ActingProfile::canUseWallet($user);
    $staff = $companyMenu && $acting && ! $owns;
    $walletUser = $acting ? (\App\Support\ActingProfile::principal($user) ?? $user) : $user;
    $dealer = $acting ?: ($owns ? $user->company : null);
@endphp

<div x-data="{ open: false }" class="header-account relative shrink-0">
    <button
        type="button"
        @click="open = !open"
        @keydown.escape.window="open = false"
        class="avatar-initials relative h-9 w-9 overflow-hidden text-[0.8125rem]"
        aria-label="{{ __('messages.my_account') }}"
        aria-haspopup="true"
        :aria-expanded="open"
    >
        {{ $user->initials() }}
        @if($avatarUrl = $user->avatarUrl())
            <img src="{{ $avatarUrl }}" alt="" class="absolute inset-0 h-full w-full object-cover" referrerpolicy="no-referrer" onerror="this.remove()">
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        x-transition
        class="absolute right-0 z-50 mt-2 w-64 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] py-2 shadow-xl"
        role="menu"
    >
        <div class="border-b border-[var(--color-border)] px-4 py-3">
            <div class="truncate font-medium">{{ $user->name }}</div>
            @if($companyMenu || $canUseWallet)
                <div class="mt-1 flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold">{{ \App\Support\Money::euros((int) $walletUser->wallet_balance_cents) }}</span>
                    @if($canUseWallet)
                        <a href="{{ route('wallet.show') }}" class="text-sm font-semibold text-brand-600">{{ __('messages.top_up') }}</a>
                    @endif
                </div>
            @endif
            <div class="truncate text-[0.8125rem] text-[var(--color-text-muted)]">{{ $user->email }}</div>
        </div>

        <div class="py-1">
            @if($canSwitch)
                <button type="button" @click="open = false; $dispatch('open-profile-switch')" class="flex w-full items-center gap-2 bg-[var(--color-accent-soft)] px-4 py-2.5 text-left text-sm font-bold text-brand-600" role="menuitem">
                    <x-icon name="user" class="h-4 w-4" />
                    {{ __('messages.switch_profile') }}
                </button>
            @endif
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="dashboard" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.my_listings') }}
            </a>
            @unless($staff)
                <a href="{{ route('payments.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="receipt" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.payment_history') }}
                </a>
                <a href="{{ route('spending.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="list" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.spending_history') }}
                </a>
            @endunless
            @if($canTopUp)
                <a href="{{ route('campaigns.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="image" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('ads.nav') }}
                </a>
            @endif
            <a href="{{ route('listings.create') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="plus" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.new_listing') }}
            </a>
            @if(! $staff && \App\Support\TendersNavigation::isVisible())
                <a href="{{ route('my.tenders.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="clock" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('tenders.my_tenders') }}
                </a>
            @endif
            @unless($companyMenu)
                <a href="{{ route('saved-searches.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="bell" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.saved_searches') }}
                </a>
                <a href="{{ route('subscriptions.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="bell" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.subscriptions') }}
                </a>
                <a href="{{ route('search-history.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="clock" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.search_history') }}
                </a>
            @endunless
            <a href="{{ route('settings') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="cog" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.settings') }}
            </a>
            @if($owns)
                <a href="{{ route('company.edit') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="building" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.company_profile') }}
                </a>
                <a href="{{ route('company.staff') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="user" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.staff') }}
                </a>
            @endif
            @if($dealer)
                <a href="{{ route('company.show', $dealer) }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="store" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.public_dealer_page') }}
                </a>
            @endif
        </div>

        <div class="border-t border-[var(--color-border)] py-1">
            @if(\App\Support\AuthenticatedAccounts::hasSeveral())
                <button type="button" @click="open = false; $dispatch('open-account-switch')" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="user" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.switch_account') }}
                </button>
            @endif
            <a href="{{ route('login', ['add' => 1]) }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="plus" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.add_profile') }}
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-red-600 hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="logout" class="h-4 w-4" />{{ __('messages.logout') }}
                </button>
            </form>
        </div>
    </div>
</div>