@props(['user', 'unread' => 0, 'tenders' => false])

@php
    $name = trim((string) $user->name);
    $email = (string) $user->email;
    $title = $name !== '' ? $name : $email;
    $initials = $user->initials();
    $avatar = $user->avatarUrl();
    $acting = \App\Support\ActingProfile::company($user);
    $companyMenu = \App\Support\ActingProfile::companyMenu($user);
    $owns = \App\Support\ActingProfile::owns($user);
    $canSwitch = \App\Support\ActingProfile::canSwitch($user);
    $canTopUp = \App\Support\ActingProfile::canTopUp($user);
    $canUseWallet = \App\Support\ActingProfile::canUseWallet($user);
    $staff = $companyMenu && $acting && ! $owns;
    $walletUser = $acting ? (\App\Support\ActingProfile::principal($user) ?? $user) : $user;
    $dealer = $acting ?: ($owns ? $user->company : null);
    if ($acting) {
        $title = (string) $acting->name;
        $avatar = $acting->logoUrl() ?: $user->avatarUrl();
        $initials = \App\Support\Initials::from($title);
    }
    $kind = $companyMenu
        ? ($staff ? __('messages.staff_role_staff') : __('messages.account_company'))
        : __('messages.private_seller');
    $rows = [
        ['href' => route('dashboard', ['section' => 'listings']), 'icon' => 'list', 'label' => __('messages.my_listings'), 'badge' => 0],
    ];
    if (! $staff) {
        $rows[] = ['href' => route('payments.index'), 'icon' => 'receipt', 'label' => __('messages.payment_history'), 'badge' => 0];
        $rows[] = ['href' => route('spending.index'), 'icon' => 'list', 'label' => __('messages.spending_history'), 'badge' => 0];
    }
    $rows[] = ['href' => route('listings.create'), 'icon' => 'plus', 'label' => __('messages.new_listing'), 'badge' => 0];
    if ($tenders && ! $staff) {
        $rows[] = ['href' => route('my.tenders.index'), 'icon' => 'clock', 'label' => __('messages.my_tenders'), 'badge' => 0];
    }
    if (! $companyMenu) {
        $rows[] = ['href' => route('saved-searches.index'), 'icon' => 'save', 'label' => __('messages.saved_searches'), 'badge' => 0];
        $rows[] = ['href' => route('subscriptions.index'), 'icon' => 'bell', 'label' => __('messages.subscriptions'), 'badge' => 0];
        $rows[] = ['href' => route('search-history.index'), 'icon' => 'clock', 'label' => __('messages.search_history'), 'badge' => 0];
    }
    $rows[] = ['href' => route('settings'), 'icon' => 'cog', 'label' => __('messages.settings'), 'badge' => 0];
    if ($owns) {
        $rows[] = ['href' => route('company.edit'), 'icon' => 'building', 'label' => __('messages.company_profile'), 'badge' => 0];
        $rows[] = ['href' => route('company.staff'), 'icon' => 'user', 'label' => __('messages.staff'), 'badge' => 0];
    }
    if ($dealer && ! $dealer->isHidden()) {
        $rows[] = ['href' => route('company.show', $dealer), 'icon' => 'store', 'label' => __('messages.public_dealer_page'), 'badge' => 0];
    }
    if ($canTopUp) {
        $rows[] = ['href' => route('campaigns.index'), 'icon' => 'image', 'label' => __('ads.nav'), 'badge' => 0];
    }
@endphp

<div class="profile-phone lg:hidden">
    <style>
        .profile-phone { background: var(--color-surface); min-height: calc(100dvh - var(--phone-nav-space, 4.5rem) - env(safe-area-inset-top, 0px)); }
        .profile-logout-row { display: flex; flex-direction: column; align-items: flex-end; gap: 8px; padding: 12px 16px 4px; }
        .profile-account-pair { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
        .profile-account-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 40px;
            padding: 0 14px;
            border: 1px solid var(--color-border);
            border-radius: 10px;
            background: var(--color-surface);
            color: var(--color-text);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }
        .profile-account-link svg { width: 16px; height: 16px; }
        .profile-logout {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 40px;
            padding: 0 14px;
            border: 1px solid var(--color-danger);
            border-radius: 10px;
            background: var(--color-surface);
            color: var(--color-danger);
            font-size: 13px;
            font-weight: 700;
        }
        .profile-logout svg { width: 16px; height: 16px; }
        .profile-identity { display: flex; flex-direction: column; align-items: center; margin-bottom: 22px; padding: 8px 20px 0; text-align: center; }
        .profile-avatar {
            width: 72px;
            height: 72px;
            border-radius: 36px;
            background: var(--color-accent-soft);
            color: var(--color-link);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            font-size: 26px;
            font-weight: 800;
        }
        .profile-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .profile-name { margin-top: 12px; font-size: 22px; font-weight: 800; line-height: 1.2; }
        .profile-balance { margin-top: 10px; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .profile-balance-amount { font-size: 18px; font-weight: 800; }
        .profile-topup { border: 1px solid var(--color-link); color: var(--color-link); border-radius: 999px; padding: 8px 14px; font-weight: 700; font-size: 13px; text-decoration: none; }
        .profile-email, .profile-kind { margin-top: 4px; color: var(--color-text-muted); }
        .profile-email { font-size: 14px; }
        .profile-kind { font-size: 13px; }
        .profile-group { border-top: 1px solid var(--color-border); border-bottom: 1px solid var(--color-border); }
        .profile-row {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 52px;
            padding: 0 20px;
            color: inherit;
            text-decoration: none;
        }
        .profile-row + .profile-row { border-top: 1px solid var(--color-border); }
        .profile-row svg { width: 20px; height: 20px; flex: none; color: var(--color-text-muted); }
        .profile-row .profile-row-chevron { width: 18px; height: 18px; }
        .profile-row-label { flex: 1; min-width: 0; font-size: 16px; font-weight: 600; }
        .profile-row-badge { color: var(--color-link); font-size: 14px; font-weight: 700; }
        button.profile-switch { width: 100%; border: 0; background: var(--color-accent-soft); color: var(--color-link); font: inherit; text-align: left; cursor: pointer; }
        button.profile-switch svg,
        button.profile-switch .profile-row-label { color: var(--color-link); }
        button.profile-switch .profile-row-label { font-weight: 800; }
        .profile-group form { margin: 0; }
        .profile-group form + .profile-row { border-top: 1px solid var(--color-border); }
    </style>

    <div class="profile-logout-row">
        @if(\App\Support\AuthenticatedAccounts::hasSeveral() && ! \App\Support\ActingProfile::impersonating($user))
            <button type="button" class="profile-account-link" @click="$dispatch('open-account-switch')">
                <x-icon name="user" />
                {{ __('messages.switch_account') }}
            </button>
        @endif
        <div class="profile-account-pair">
            @if($user->isAdmin())
                <a href="{{ route('admin.home') }}" class="profile-account-link">
                    <x-icon name="dashboard" />
                    {{ __('admin.title') }}
                </a>
            @endif
            <a href="{{ route('login', ['add' => 1]) }}" class="profile-account-link">
                <x-icon name="plus" />
                {{ __('messages.add_profile') }}
            </a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="profile-logout">
                <x-icon name="logout" />
                {{ __('messages.logout') }}
            </button>
        </form>
    </div>

    <div class="profile-identity">
        <div class="profile-avatar">
            @if($avatar)
                <img src="{{ $avatar }}" alt="">
            @else
                {{ $initials }}
            @endif
        </div>
        <div class="profile-name">{{ $title }}</div>
        @if(($companyMenu || $canUseWallet) && ! $user->isAdmin())
            <div class="profile-balance">
                <span class="profile-balance-amount">{{ \App\Support\Money::euros((int) $walletUser->wallet_balance_cents) }}</span>
                @if($canUseWallet)
                    <a href="{{ route('wallet.show') }}" class="profile-topup">{{ __('messages.top_up') }}</a>
                @endif
            </div>
        @endif
        @if($name !== '')
            <div class="profile-email">{{ $email }}</div>
        @endif
        <div class="profile-kind">{{ $kind }}</div>
    </div>

    <div class="profile-group">
        @if($canSwitch)
            @if($acting && ! $user->isCompany())
                <form method="POST" action="{{ route('profile.switch') }}">
                    @csrf
                    <input type="hidden" name="profile" value="personal">
                    <button type="submit" class="profile-row profile-switch">
                        <x-icon name="user" />
                        <span class="profile-row-label" data-profile-action="personal">{{ __('messages.profile_personal') }}</span>
                    </button>
                </form>
            @else
                <button type="button" class="profile-row profile-switch" @click="$dispatch('open-profile-switch')">
                    <x-icon name="store" />
                    <span class="profile-row-label" data-profile-action="company">{{ __('messages.switch_to_company') }}</span>
                    <x-icon name="chevron-right" class="profile-row-chevron" />
                </button>
            @endif
        @endif
        @foreach($rows as $row)
            <a href="{{ $row['href'] }}" class="profile-row">
                <x-icon :name="$row['icon']" />
                <span class="profile-row-label">{{ $row['label'] }}</span>
                @if($row['badge'] > 0)
                    <span class="profile-row-badge">{{ $row['badge'] > 99 ? '99+' : $row['badge'] }}</span>
                @endif
                <x-icon name="chevron-right" class="profile-row-chevron" />
            </a>
        @endforeach
    </div>
</div>
