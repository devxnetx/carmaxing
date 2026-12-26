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
    $drawerName = $acting ? (string) $acting->name : (string) ($user->name ?: $user->email);
    $drawerInitials = $acting ? \App\Support\Initials::from($drawerName) : $user->initials();
    $drawerImage = $acting ? $acting->logoUrl() : $user->avatarUrl();
@endphp

<div
    x-data="{ open: false }"
    x-effect="document.body.classList.toggle('account-drawer-open', open)"
    @click.outside="if (!$event.target.closest('#account-drawer')) open = false"
    @close-account-drawer.window="open = false"
    @keydown.escape.window="open = false"
    class="header-account shrink-0"
>
    <style>
        .account-drawer {
            position: fixed;
            top: 0;
            right: 0;
            bottom: 0;
            z-index: 30;
            display: flex;
            width: 18rem;
            flex-direction: column;
            border-left: 1px solid var(--color-border);
            background: var(--color-surface);
            transform: translateX(100%);
            transition: transform 200ms ease;
            pointer-events: none;
        }
        .account-drawer-head {
            box-sizing: border-box;
            display: flex;
            height: 4rem;
            flex: none;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            border-bottom: 1px solid var(--color-border);
            padding: 0 1rem;
        }
        .account-drawer-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow: auto;
        }
        body.account-drawer-open .account-drawer {
            transform: none;
            pointer-events: auto;
        }
        @media (min-width: 1024px) {
            body > .site-header,
            body > .site-banner,
            body > main,
            body > footer {
                transition: margin-right 200ms ease;
            }
            body.account-drawer-open > .site-header,
            body.account-drawer-open > .site-banner,
            body.account-drawer-open > main,
            body.account-drawer-open > footer {
                margin-right: 18rem;
            }
            body.account-drawer-open .site-rail { display: none; }
            body.account-drawer-open .flash-toasts { right: calc(18rem + 1rem) !important; }
            body.account-drawer-open .compare-tray { right: calc(18rem + 1.5rem); }
            body.account-drawer-open .cookie-banner { right: 18rem; }
        }
        @media (max-width: 1023px) {
            .account-drawer { display: none; }
        }
        @media print {
            .account-drawer { display: none !important; }
            body.account-drawer-open > .site-header,
            body.account-drawer-open > .site-banner,
            body.account-drawer-open > main,
            body.account-drawer-open > footer {
                margin-right: 0 !important;
            }
        }
    </style>
    <button
        type="button"
        @click="open = !open; if (open) $dispatch('close-admin-drawer')"
        @class([
            'dealer-logo h-9 w-9 text-[0.8125rem]' => (bool) $acting,
            'avatar-initials relative h-9 w-9 overflow-hidden text-[0.8125rem]' => ! $acting,
        ])
        aria-label="{{ __('messages.my_account') }}"
        aria-controls="account-drawer"
        aria-haspopup="dialog"
        :aria-expanded="open"
    >
        @unless($acting && $drawerImage)
            {{ $drawerInitials }}
        @endunless
        @if($drawerImage)
            <img src="{{ $drawerImage }}" alt="" @class(['absolute inset-0 h-full w-full object-cover' => ! $acting]) referrerpolicy="no-referrer" onerror="this.remove()">
        @endif
    </button>

    <template x-teleport="body">
    <aside
        id="account-drawer"
        class="account-drawer"
        role="dialog"
        aria-label="{{ $drawerName }}"
        :aria-hidden="(!open).toString()"
        :inert="!open"
    >
        <div class="account-drawer-head">
            <div class="flex min-w-0 items-center gap-2">
                <div @class([
                    'dealer-logo h-9 w-9 shrink-0 text-sm' => (bool) $acting,
                    'avatar-initials relative h-9 w-9 shrink-0 overflow-hidden text-sm' => ! $acting,
                ]) aria-hidden="true">
                    @unless($acting && $drawerImage)
                        {{ $drawerInitials }}
                    @endunless
                    @if($drawerImage)
                        <img src="{{ $drawerImage }}" alt="" @class(['absolute inset-0 h-full w-full object-cover' => ! $acting, 'h-full w-full object-cover' => (bool) $acting]) referrerpolicy="no-referrer" onerror="this.remove()">
                    @endif
                </div>
                <div class="min-w-0 truncate font-medium">{{ $drawerName }}</div>
            </div>
            <button
                type="button"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[var(--color-text)] transition hover:bg-[var(--color-surface-3)]"
                @click="open = false"
                aria-label="{{ __('messages.close') }}"
            >
                <x-icon name="x" class="h-5 w-5" />
            </button>
        </div>

        <div class="account-drawer-body">
        <div class="border-b border-[var(--color-border)] px-4 py-3">
            @if(($companyMenu || $canUseWallet) && ! $user->isAdmin())
                <div class="mb-1 flex items-center justify-between gap-2">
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
                @if($acting && ! $user->isCompany())
                    <form method="POST" action="{{ route('profile.switch') }}">
                        @csrf
                        <input type="hidden" name="profile" value="personal">
                        <button type="submit" class="flex w-full items-center gap-2 bg-[var(--color-accent-soft)] px-4 py-2.5 text-left text-sm font-bold text-brand-600" role="menuitem">
                            <x-icon name="user" class="h-4 w-4" />
                            <span data-profile-action="personal">{{ __('messages.profile_personal') }}</span>
                        </button>
                    </form>
                @else
                    <button type="button" @click="open = false; $dispatch('open-profile-switch')" class="flex w-full items-center gap-2 bg-[var(--color-accent-soft)] px-4 py-2.5 text-left text-sm font-bold text-brand-600" role="menuitem">
                        <x-icon name="store" class="h-4 w-4" />
                        <span data-profile-action="company">{{ __('messages.switch_to_company') }}</span>
                    </button>
                @endif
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
            @if($dealer && ! $dealer->isHidden())
                <a href="{{ route('company.show', $dealer) }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="store" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.public_dealer_page') }}
                </a>
            @endif
        </div>

        <div class="border-t border-[var(--color-border)] py-1">
            @if(\App\Support\AuthenticatedAccounts::hasSeveral() && ! \App\Support\ActingProfile::impersonating($user))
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
    </aside>
    </template>
</div>