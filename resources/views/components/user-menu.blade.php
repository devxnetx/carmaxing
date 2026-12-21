@props(['user', 'unread' => null])

<div x-data="{ open: false }" class="header-account relative shrink-0">
    <button
        type="button"
        @click="open = !open"
        @keydown.escape.window="open = false"
        class="relative flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full border border-[var(--color-border)] text-[var(--color-text)] transition hover:border-brand-500"
        aria-label="{{ __('messages.my_account') }}"
        aria-haspopup="true"
        :aria-expanded="open"
    >
        <x-icon name="user" class="h-5 w-5" />
        @if($avatarUrl = $user->avatarUrl())
            <img src="{{ $avatarUrl }}" alt="" class="absolute inset-0 h-full w-full object-cover" referrerpolicy="no-referrer" onerror="this.remove()">
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="open = false"
        x-transition
        class="absolute right-0 z-50 mt-2 w-56 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] py-2 shadow-xl"
        role="menu"
    >
        <div class="border-b border-[var(--color-border)] px-4 py-3">
            <div class="truncate font-medium">{{ $user->name }}</div>
            <div class="mt-1 flex items-center justify-between gap-2">
                <span class="text-sm font-semibold">{{ \App\Support\Money::euros((int) $user->wallet_balance_cents) }}</span>
                <a href="{{ route('wallet.show') }}" class="text-sm font-semibold text-brand-600">{{ __('messages.top_up') }}</a>
            </div>
            <div class="truncate text-xs text-[var(--color-text-muted)]">{{ $user->email }}</div>
        </div>

        <div class="py-1">
            @php $chatUnread = $unread ?? app(\App\Services\ListingChat::class)->unreadCount($user); @endphp
            <a href="{{ route('messages.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="bell" class="h-4 w-4 text-[var(--color-text-muted)]" />Съобщения
                @if($chatUnread > 0)
                    <span class="ml-auto text-xs font-semibold text-brand-600">{{ $chatUnread }}</span>
                @endif
            </a>
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="dashboard" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.my_listings') }}
            </a>
            <a href="{{ route('payments.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="receipt" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.payment_history') }}
            </a>
            <a href="{{ route('spending.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="list" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.spending_history') }}
            </a>
            @if($user->isCompany())
                <a href="{{ route('campaigns.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="image" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('ads.nav') }}
                </a>
            @endif
            <a href="{{ route('listings.create') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="plus" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.new_listing') }}
            </a>
            @if(\App\Support\TendersNavigation::isVisible())
                <a href="{{ route('my.tenders.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="clock" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('tenders.my_tenders') }}
                </a>
            @endif
            <a href="{{ route('favorites.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="heart" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.my_favorites') }}
            </a>
            <a href="{{ route('saved-searches.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="bell" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.saved_searches') }}
            </a>
            <a href="{{ route('subscriptions.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="bell" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.subscriptions') }}
            </a>
            <a href="{{ route('search-history.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="clock" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.search_history') }}
            </a>
            <a href="{{ route('compare.index') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="compare" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.compare') }}
            </a>
            <a href="{{ route('settings') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                <x-icon name="cog" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.settings') }}
            </a>
            @if($user->isCompany() && $user->company)
                <a href="{{ route('company.edit') }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="building" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.company_profile') }}
                </a>
                <a href="{{ route('company.show', $user->company) }}" class="flex items-center gap-2 px-4 py-2.5 text-sm hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="store" class="h-4 w-4 text-[var(--color-text-muted)]" />{{ __('messages.public_dealer_page') }}
                </a>
            @endif
        </div>

        <div class="border-t border-[var(--color-border)] py-1">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-red-600 hover:bg-[var(--color-surface-3)]" role="menuitem">
                    <x-icon name="logout" class="h-4 w-4" />{{ __('messages.logout') }}
                </button>
            </form>
        </div>
    </div>
</div>