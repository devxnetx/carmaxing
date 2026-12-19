@php
    use App\Support\CookieConsent;
    $cookieConsent = CookieConsent::fromRequest();
    $activeTheme = $cookieConsent->guestTheme(auth()->user()?->theme ?: 'light');
    $compareCount = count(app(\App\Services\CompareService::class)->ids(request()));
    $favoriteCount = auth()->check() ? auth()->user()->favorites()->count() : 0;
    $messageCount = auth()->check() ? app(\App\Services\ListingChat::class)->unreadCount(auth()->user()) : 0;
    $chatInbox = request()->routeIs('messages.index', 'messages.show');
    $showRails = ! $chatInbox && ! \App\Support\Device::isMobile();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ $activeTheme === 'dark' ? 'dark' : '' }}"
      data-functional-cookies="{{ $cookieConsent->allowsFunctional() ? '1' : '0' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#2563eb">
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
    <link rel="sitemap" type="application/xml" title="Sitemap" href="{{ route('sitemap') }}">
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
    </style>
    @vite(['resources/css/app.css'])
    <style>
        .site-rails { display: flex; flex: 1 1 auto; flex-direction: column; width: 100%; }
        .site-rails-center { display: flex; flex: 1 1 auto; flex-direction: column; min-width: 0; width: 100%; }
        .site-rail { display: none; }
        @media (min-width: 1440px) {
            .site-rails {
                display: grid;
                grid-template-columns: 160px minmax(0, 1fr) 160px;
                column-gap: 16px;
                align-items: stretch;
                max-width: 1664px;
                margin-inline: auto;
                padding-inline: 16px;
            }
            .site-rail { display: block; }
            .site-rail-stick { position: sticky; top: 16px; width: 160px; }
        }
        @media print {
            .site-rail { display: none !important; }
            .site-rails { display: block !important; max-width: none !important; padding: 0 !important; }
        }
    </style>
    <x-seo.website-jsonld />
    @stack('jsonld')
</head>
<body class="flex min-h-screen flex-col pb-16 lg:pb-0{{ $chatInbox ? ' chat-inbox' : '' }}">
    @if($showRails)
        <div class="site-rails">
            <div class="site-rail">
                <div class="site-rail-stick" data-rail-url="{{ route('ads.rail', 'rail_left') }}"></div>
            </div>
            <div class="site-rails-center">
    @endif
    <header class="site-header sticky top-0 z-50 border-b border-[var(--color-border)] bg-[var(--color-surface)]">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3">
            <div class="flex items-center gap-2">
                <x-mobile-nav />
                <a href="{{ route('home') }}" class="shrink-0 hover:opacity-90" aria-label="{{ config('app.name', 'CARMAXING') }}">
                    <x-logo size="md" :show-text="false" />
                </a>
                <div class="flex items-center gap-2">
                    <x-theme-switch />
                    <div class="flex h-7 items-stretch overflow-hidden rounded-full border border-[var(--color-border)] text-xs font-semibold">
                        <a href="{{ route('locale.switch', 'bg') }}" class="flex items-center px-2 {{ app()->getLocale() === 'bg' ? 'bg-brand-600 text-white' : '' }}">BG</a>
                        <a href="{{ route('locale.switch', 'en') }}" class="flex items-center px-2 {{ app()->getLocale() === 'en' ? 'bg-brand-600 text-white' : '' }}">EN</a>
                    </div>
                </div>

            <nav class="hidden items-center gap-1 lg:flex">
                <a href="{{ route('search.form') }}" class="btn-secondary text-sm">{{ __('messages.search') }}</a>
                <a href="{{ route('dealers.index') }}" class="btn-secondary text-sm">{{ __('messages.dealers_nav') }}</a>
                <a href="{{ route('listings.newest') }}" class="btn-secondary text-sm">{{ __('messages.newest_nav') }}</a>
                @guest
                    <a href="{{ route('login') }}" class="btn-primary text-sm">{{ __('messages.login') }}</a>
                @else
                    <a href="{{ route('listings.create') }}" class="btn-primary text-sm">{{ __('messages.publish_listing') }}</a>
                @endguest
            </nav>
            <div class="lg:hidden">
                @guest
                    <a href="{{ route('login') }}" class="btn-primary px-3 py-2 text-xs">{{ __('messages.login') }}</a>
                @else
                    <a href="{{ route('listings.create') }}" class="btn-primary px-3 py-2 text-xs">{{ __('messages.publish_short') }}</a>
                @endguest
            </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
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
                <x-header-count
                    :href="auth()->check() ? route('messages.index') : route('login')"
                    icon="send"
                    :label="__('messages.messages_nav')"
                    :count="$messageCount"
                    :active="request()->routeIs('messages.*')"
                />
                @auth
                    @if(auth()->user()->isAdmin())
                        <x-admin-menu />
                    @endif
                    <x-user-menu :user="auth()->user()" :unread="$messageCount" />
                @endauth
            </div>
        </div>
    </header>

    @if(session('toast'))
        <div
            class="no-print"
            style="position:fixed;top:1rem;left:1rem;right:1rem;z-index:80;display:flex;justify-content:center;"
            x-data="{ show: true }"
            x-show="show"
            x-init="setTimeout(() => show = false, 3200)"
        >
            <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200" style="max-width:28rem;">
                {{ session('toast') }}
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="no-print mx-auto mt-4 max-w-7xl px-4">
            <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200">
                {{ session('success') }}
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="no-print mx-auto mt-4 max-w-7xl px-4">
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950 dark:text-red-200">
                {{ session('error') }}
            </div>
        </div>
    @endif

    <main class="flex-1">
        @yield('content')
    </main>

    @unless($chatInbox)
        <x-footer />
    @endunless
    @if($showRails)
            </div>
            <div class="site-rail">
                <div class="site-rail-stick" data-rail-url="{{ route('ads.rail', 'rail_right') }}"></div>
            </div>
        </div>
    @endif
    <x-bottom-nav :favorites="$favoriteCount" :messages="$messageCount" />
    <x-compare-tray />
    <x-cookie-consent />
    <x-subscription-prompt-modal />
    @stack('scripts')
    @vite(['resources/js/app.js'])
    <script>
        (function () {
            var query = window.matchMedia('(min-width: 1440px)');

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
                document.querySelectorAll('[data-rail-url]').forEach(function (el) {
                    if (el.getAttribute('data-rail-state') === 'done') {
                        return;
                    }
                    el.setAttribute('data-rail-state', 'done');
                    fetch(el.getAttribute('data-rail-url'), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                        credentials: 'same-origin',
                    }).then(function (response) {
                        return response.text();
                    }).then(function (html) {
                        if (!html) {
                            return;
                        }
                        el.innerHTML = html;
                        mount(el);
                    }).catch(function () {
                        el.setAttribute('data-rail-state', '');
                    });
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