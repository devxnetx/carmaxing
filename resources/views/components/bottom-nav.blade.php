@props(['favorites' => 0, 'messages' => 0])

@php
    $favoriteCount = (int) $favorites;
    $messageCount = (int) $messages;
    $user = auth()->user();
    $tabs = [
        [
            'id' => 'home',
            'label' => __('messages.home'),
            'href' => route('home'),
            'active' => request()->routeIs('home'),
            'badge' => 0,
        ],
        [
            'id' => 'favorites',
            'label' => __('messages.my_favorites'),
            'href' => $user ? route('favorites.index') : route('login'),
            'active' => request()->routeIs('favorites.*'),
            'badge' => $favoriteCount,
        ],
        [
            'id' => 'create',
            'label' => __('messages.new_listing'),
            'href' => $user ? route('listings.create') : route('login'),
            'active' => request()->routeIs('listings.create', 'listings.edit'),
            'badge' => 0,
        ],
        [
            'id' => 'messages',
            'label' => __('messages.messages_nav'),
            'href' => $user ? route('messages.index') : route('login'),
            'active' => request()->routeIs('messages.*'),
            'badge' => $messageCount,
        ],
        [
            'id' => 'account',
            'label' => __('messages.profile_nav'),
            'href' => $user ? route('dashboard') : route('login'),
            'active' => request()->routeIs('dashboard'),
            'badge' => 0,
        ],
    ];
@endphp

<nav class="phone-nav no-print" aria-label="{{ __('messages.mobile_nav') }}">
    <style>
        .phone-nav { display: none; }
        :root {
            /* 6 + 4 + 22 + 2 + 16 + 4 + 12, kept in step with the padding and label below */
            --phone-nav-space: calc(66px + env(safe-area-inset-bottom, 0px));
        }
        @media (max-width: 1023px) {
            .phone-nav {
                display: flex;
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                z-index: 40;
                background: var(--color-surface);
                padding-top: 6px;
                padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
            }
            body.pb-16 {
                padding-top: env(safe-area-inset-top, 0px);
                padding-bottom: var(--phone-nav-space);
            }
        }
        .phone-nav-item {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            padding: 4px 0;
            color: var(--color-text-muted);
            font-size: 13px;
            font-weight: 600;
            line-height: 16px;
            text-decoration: none;
        }
        .phone-nav-item.is-on,
        .phone-nav-item.is-create { color: var(--color-brand-600); }
        .phone-nav-glyph { position: relative; display: flex; align-items: center; justify-content: center; height: 22px; }
        .phone-nav-ico { width: 20px; height: 20px; display: block; }
        .phone-nav-create {
            width: 36px;
            height: 36px;
            margin-top: -8px;
            border-radius: 18px;
            background: var(--color-brand-600);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .phone-nav-item.is-on .phone-nav-create { background: var(--color-brand-700); }
        .phone-nav-create svg { width: 22px; height: 22px; display: block; }
        .phone-nav-badge {
            position: absolute;
            top: -7px;
            right: -12px;
            min-width: 16px;
            height: 16px;
            padding: 0 3px;
            border-radius: 8px;
            background: var(--color-brand-600);
            color: #fff;
            font-size: 9px;
            font-weight: 800;
            line-height: 16px;
            text-align: center;
        }
        .phone-nav-avatar {
            width: 22px;
            height: 22px;
            border-radius: 11px;
            overflow: hidden;
            border: 1px solid var(--color-border);
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--color-surface-3);
        }
        .phone-nav-item.is-on .phone-nav-avatar { border-color: var(--color-brand-600); }
        .phone-nav-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .phone-nav-label { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    </style>

    @foreach($tabs as $tab)
        <a href="{{ $tab['href'] }}" class="phone-nav-item {{ $tab['id'] === 'create' ? 'is-create' : '' }} {{ $tab['active'] ? 'is-on' : '' }}">
            <span class="phone-nav-glyph">
                @if($tab['id'] === 'create')
                    <span class="phone-nav-create">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M18.9 6.1A1.6 1.6 0 0 0 17.5 5h-11c-.66 0-1.2.4-1.4 1.1L3 12v7.2c0 .4.4.8.8.8h1.2c.4 0 .8-.4.8-.8V18h12.4v1.2c0 .4.4.8.8.8H20c.4 0 .8-.4.8-.8V12l-1.9-5.9zM6.6 16.2a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3zm10.8 0a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3zM5.2 11l1.3-4h11l1.3 4H5.2z" />
                        </svg>
                    </span>
                @elseif($tab['id'] === 'account' && $user)
                    <span class="phone-nav-avatar">
                        @if($avatar = $user->avatarUrl())
                            <img src="{{ $avatar }}" alt="" referrerpolicy="no-referrer">
                        @else
                            <svg class="phone-nav-ico" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.2" /><path d="M5.2 19.5c1.3-3.2 3.7-4.8 6.8-4.8s5.5 1.6 6.8 4.8z" /></svg>
                        @endif
                    </span>
                @else
                    <svg class="phone-nav-ico" viewBox="0 0 24 24" aria-hidden="true"
                         @if($tab['active']) fill="currentColor" @else fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" @endif>
                        @if($tab['id'] === 'home')
                            @if($tab['active'])
                                <path d="M12 3.1 3 11v10h6.2v-6.2h5.6V21H21V11z" />
                            @else
                                <path d="M4 11.2 12 4l8 7.2V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1z" />
                            @endif
                        @elseif($tab['id'] === 'favorites')
                            <path d="M12 20.4c-4.1-3-7.4-6-9-8.6C1 8.7 2.5 5.4 5.7 4.4c1.8-.6 3.7 0 5 1.4 1.3-1.4 3.2-2 5-1.4 3.2 1 4.7 4.3 2.7 7.4-1.6 2.6-4.9 5.6-9 8.6z" />
                        @elseif($tab['id'] === 'messages')
                            @if($tab['active'])
                                <path d="M12 3.2a8.3 8.3 0 0 0-7.1 12.6L3.4 20.6l4.4-1.4A8.3 8.3 0 1 0 12 3.2z" />
                            @else
                                <path d="M7 17.6 4.8 20v-3.4A7.6 7.6 0 1 1 7 17.6z" />
                            @endif
                        @else
                            @if($tab['active'])
                                <circle cx="12" cy="8" r="3.3" /><path d="M5.2 19.6c1.3-3.2 3.7-4.8 6.8-4.8s5.5 1.6 6.8 4.8z" />
                            @else
                                <circle cx="12" cy="8" r="3.1" /><path d="M5.6 19.2c1.2-2.8 3.5-4.3 6.4-4.3s5.2 1.5 6.4 4.3" />
                            @endif
                        @endif
                    </svg>
                @endif
                @if($tab['badge'] > 0)
                    <span class="phone-nav-badge">{{ $tab['badge'] > 99 ? '99+' : $tab['badge'] }}</span>
                @endif
            </span>
            <span class="phone-nav-label">{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
