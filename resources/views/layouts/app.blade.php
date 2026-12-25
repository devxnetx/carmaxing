@php
    use App\Support\CookieConsent;
    $cookieConsent = CookieConsent::fromRequest();
    $activeTheme = $cookieConsent->guestTheme(auth()->user()?->theme ?: 'light');
    $compareIds = app(\App\Services\CompareService::class)->ids(request());
    $compareCount = count($compareIds);
    $favoriteCount = auth()->check() ? auth()->user()->favorites()->count() : 0;
    $messageCount = auth()->check() ? app(\App\Services\ListingChat::class)->unreadCount(auth()->user()) : 0;
    $chatInbox = request()->routeIs('messages.index', 'messages.show');
    $quietRails = request()->routeIs(
        'login',
        'login.code.show',
        'listings.create',
        'listings.edit',
        'dashboard',
        'settings',
        'wallet.show',
        'payments.index',
        'spending.index',
        'favorites.index',
        'saved-searches.index',
        'search-history.index',
        'messages.*',
        'company.edit',
        'company.staff',
        'company.staff.*',
        'campaigns.index',
        'campaigns.create',
        'onboarding.show',
        'subscriptions.index',
        'staff.invite',
    );
    $showRails = ! $chatInbox && ! $quietRails && ! \App\Support\Device::isMobile();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ $activeTheme === 'dark' ? 'dark' : '' }}"
      data-functional-cookies="{{ $cookieConsent->allowsFunctional() ? '1' : '0' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $activeTheme === 'dark' ? '#151b26' : '#ffffff' }}">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="/favicon-16x16.png" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    @php
        $socialTitle = trim($__env->yieldContent('title')) ?: config('app.name');
        $socialDescription = trim($__env->yieldContent('meta_description')) ?: __('messages.footer_mission');
        $socialUrl = trim($__env->yieldContent('canonical')) ?: url()->current();
        $socialImage = trim($__env->yieldContent('meta_image')) ?: url('/apple-touch-icon.png');
        $socialImageAlt = trim($__env->yieldContent('meta_image_alt')) ?: $socialTitle;
        $socialType = trim($__env->yieldContent('meta_type')) ?: 'website';
    @endphp
    <title>{{ $socialTitle }}</title>
    <meta name="description" content="{{ $socialDescription }}">
    <link rel="canonical" href="{{ $socialUrl }}">
    <link rel="sitemap" type="application/xml" title="{{ __('messages.sitemap') }}" href="{{ route('sitemap') }}">
    <x-seo.social-meta
        :title="$socialTitle"
        :description="$socialDescription"
        :url="$socialUrl"
        :image="$socialImage"
        :image-alt="$socialImageAlt"
        :type="$socialType"
    />
    @stack('meta')
    <style>
        @media (max-width: 1023px) {
            header.site-header { display: none !important; }
        }
        .site-brand { display: flex; align-items: center; height: 2.25rem; line-height: 1; }
        .site-brand img { display: block; }
    </style>
    @vite(['resources/css/app.css'])
    <style>
        .site-rail { display: none; }
        @media (min-width: 1664px) {
            .site-rail {
                display: block;
                position: fixed;
                top: 5rem;
                z-index: 30;
                width: 160px;
            }
            .site-rail-left { left: calc(50vw - 640px - 176px); }
            .site-rail-right { right: calc(50vw - 640px - 176px); }
            .site-rail-stick { width: 160px; }
        }
        @media print {
            .site-rail { display: none !important; }
        }
    </style>
    <x-seo.website-jsonld />
    @stack('jsonld')
</head>
<body data-compare="{{ implode(',', $compareIds) }}" class="flex min-h-screen flex-col pb-16 lg:pb-0{{ $chatInbox ? ' chat-inbox' : '' }}">
    @if(!empty($staffInviteBanner) && $staffInviteBanner->company)
        <div class="site-banner relative z-[70] flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm" style="background:#facc15;color:#422006">
            <p class="min-w-0 flex-1 font-semibold">{{ __('messages.staff_invite_screen', ['company' => $staffInviteBanner->company->name]) }}</p>
            <div class="flex items-center gap-2">
                <a href="{{ route('staff.invite') }}" class="rounded-full bg-[#422006] px-3 py-1.5 font-semibold text-[#facc15]">{{ __('messages.staff_invite_open') }}</a>
                <form method="POST" action="{{ route('staff.invite.dismiss') }}">
                    @csrf
                    <button type="submit" class="rounded-full border border-[#422006] px-3 py-1.5 font-semibold">{{ __('messages.staff_invite_later') }}</button>
                </form>
            </div>
        </div>
    @endif
    @if($showRails)
        <div class="site-rail site-rail-left">
            <div class="site-rail-stick" data-rail-url="{{ route('ads.rail') }}"></div>
        </div>
        <div class="site-rail site-rail-right">
            <div class="site-rail-stick"></div>
        </div>
    @endif
    <header class="site-header sticky top-0 z-50 border-b border-[var(--color-border)] bg-[var(--color-surface)]">
        <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-4 px-4">
            <div class="flex min-w-0 items-center gap-5">
                <a href="{{ route('home') }}" class="site-brand shrink-0 hover:opacity-90" aria-label="{{ config('app.name', 'CARMAXING') }}">
                    <x-logo size="sm" />
                </a>
                <nav class="flex items-center gap-1" aria-label="{{ __('messages.menu') }}">
                    @foreach([
                        ['route' => 'search.form', 'label' => __('messages.search'), 'active' => ['search', 'search.form']],
                        ['route' => 'dealers.index', 'label' => __('messages.dealers_nav'), 'active' => ['dealers.*', 'company.show']],
                        ['route' => 'listings.newest', 'label' => __('messages.newest_nav'), 'active' => ['listings.newest']],
                    ] as $link)
                        <a
                            href="{{ route($link['route']) }}"
                            @class(['site-nav-link', 'is-on' => request()->routeIs($link['active'])])
                            @if(request()->routeIs($link['active'])) aria-current="page" @endif
                        >{{ $link['label'] }}</a>
                    @endforeach
                </nav>
            </div>

            <div class="flex shrink-0 items-center gap-3">
                <a href="{{ auth()->check() ? route('listings.create') : route('login') }}" class="btn-primary">
                    <x-icon name="plus" class="h-4 w-4" />{{ __('messages.publish_listing') }}
                </a>
                <x-theme-switch />
                <x-locale-switch />
                <div class="flex items-center gap-1">
                    <x-header-count
                        :href="route('compare.index')"
                        icon="compare"
                        :label="__('messages.compare')"
                        :count="$compareCount"
                        event="compare"
                        :active="request()->routeIs('compare.*')"
                    />
                    <x-header-count
                        :href="auth()->check() ? route('favorites.index') : route('login')"
                        icon="heart"
                        :label="__('messages.my_favorites')"
                        :count="$favoriteCount"
                        :active="request()->routeIs('favorites.*')"
                    />
                    @auth
                        <x-header-count
                            :href="route('messages.index')"
                            icon="send"
                            :label="__('messages.messages_nav')"
                            :count="$messageCount"
                            :active="request()->routeIs('messages.*')"
                        />
                        @if(auth()->user()->isAdmin())
                            <x-admin-menu />
                        @endif
                    @endauth
                </div>
                @auth
                    <x-user-menu :user="auth()->user()" />
                @else
                    <a href="{{ route('login') }}" class="header-login btn-secondary shrink-0">{{ __('messages.login') }}</a>
                @endauth
            </div>
        </div>
    </header>

    <x-flash-toasts />

    <main class="flex-1">
        @yield('content')
    </main>

    @unless($chatInbox)
        <x-footer />
    @endunless
    <x-bottom-nav :favorites="$favoriteCount" :messages="$messageCount" />
    @auth
        <x-profile-switch :user="auth()->user()" />
        @unless(\App\Support\ActingProfile::impersonating())
            <x-account-switch />
        @endunless
    @endauth
    <x-compare-tray />
    <x-cookie-consent />
    <x-subscription-prompt-modal />
    @stack('scripts')
    @vite(['resources/js/app.js'])
    <script>
        (function () {
            var query = window.matchMedia('(min-width: 1664px)');

            function visible(el) {
                var node = el;
                while (node && node !== document.documentElement) {
                    var style = window.getComputedStyle(node);
                    if (style.display === 'none' || style.visibility === 'hidden') {
                        return false;
                    }
                    node = node.parentElement;
                }
                return true;
            }

            function ensureScript(client) {
                if (document.querySelector('script[data-adsense-loader]')) {
                    return;
                }
                var script = document.createElement('script');
                script.async = true;
                script.dataset.adsenseLoader = '1';
                script.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' + encodeURIComponent(client);
                script.crossOrigin = 'anonymous';
                document.head.appendChild(script);
            }

            function mount(root) {
                (root || document).querySelectorAll('[data-adsense-slot]').forEach(function (el) {
                    if (el.getAttribute('data-adsense-mounted') === '1' || !visible(el)) {
                        return;
                    }
                    var client = el.getAttribute('data-adsense-client');
                    var slot = el.getAttribute('data-adsense-slot');
                    if (!client || !slot) {
                        return;
                    }
                    el.setAttribute('data-adsense-mounted', '1');
                    ensureScript(client);
                    var ins = document.createElement('ins');
                    ins.className = 'adsbygoogle';
                    ins.style.display = 'inline-block';
                    ins.style.width = el.getAttribute('data-adsense-width') + 'px';
                    ins.style.height = el.getAttribute('data-adsense-height') + 'px';
                    ins.setAttribute('data-ad-client', client);
                    ins.setAttribute('data-ad-slot', slot);
                    ins.setAttribute('data-full-width-responsive', 'false');
                    el.appendChild(ins);
                    (window.adsbygoogle = window.adsbygoogle || []).push({});
                });
            }

            function loadRails() {
                if (!query.matches) {
                    return;
                }
                var source = document.querySelector('[data-rail-url]');
                if (!source || source.getAttribute('data-rail-state') === 'done') {
                    return;
                }
                source.setAttribute('data-rail-state', 'done');
                fetch(source.getAttribute('data-rail-url'), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                    credentials: 'same-origin',
                }).then(function (response) {
                    return response.text();
                }).then(function (html) {
                    if (!html) {
                        return;
                    }
                    document.querySelectorAll('.site-rail-stick').forEach(function (el) {
                        el.innerHTML = html;
                        mount(el);
                    });
                }).catch(function () {
                    source.setAttribute('data-rail-state', '');
                });
            }

            mount(document);
            loadRails();
            query.addEventListener('change', function () {
                loadRails();
                mount(document);
            });
            window.addEventListener('resize', function () { mount(document); });
        })();
    </script>
</body>
</html>