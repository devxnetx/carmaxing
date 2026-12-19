@php
    use App\Support\CookieConsent;
    $cookieConsent = CookieConsent::fromRequest();
    $activeTheme = $cookieConsent->guestTheme(auth()->user()?->theme ?: 'light');
    $compareCount = count(app(\App\Services\CompareService::class)->ids(request()));
    $favoriteCount = auth()->check() ? auth()->user()->favorites()->count() : 0;
    $messageCount = auth()->check() ? app(\App\Services\ListingChat::class)->unreadCount(auth()->user()) : 0;
    $chatInbox = request()->routeIs('messages.index', 'messages.show');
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
    <x-seo.website-jsonld />
    @stack('jsonld')
</head>
<body class="flex min-h-screen flex-col pb-16 lg:pb-0{{ $chatInbox ? ' chat-inbox' : '' }}">
    <header class="site-header sticky top-0 z-50 border-b border-[var(--color-border)] bg-[var(--color-surface)]">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3">
            <div class="flex items-center gap-2">
                <x-mobile-nav />
                <a href="{{ route('home') }}" class="shrink-0 hover:opacity-90" aria-hidden="true" tabindex="-1">
                    <x-logo size="md" :show-text="false" />
                </a>
                <div class="flex flex-col items-start gap-1">
                    <a href="{{ route('home') }}" class="leading-none hover:opacity-90" aria-label="{{ config('app.name', 'CARMAXING') }}">
                        <x-logo size="sm" :show-icon="false" />
                    </a>
                    <div class="flex items-center gap-2">
                        <x-theme-switch />
                        <div class="flex h-7 items-stretch overflow-hidden rounded-full border border-[var(--color-border)] text-xs font-semibold">
                            <a href="{{ route('locale.switch', 'bg') }}" class="flex items-center px-2 {{ app()->getLocale() === 'bg' ? 'bg-brand-600 text-white' : '' }}">BG</a>
                            <a href="{{ route('locale.switch', 'en') }}" class="flex items-center px-2 {{ app()->getLocale() === 'en' ? 'bg-brand-600 text-white' : '' }}">EN</a>
                        </div>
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
    <x-bottom-nav :favorites="$favoriteCount" :messages="$messageCount" />
    <x-compare-tray />
    <x-cookie-consent />
    <x-subscription-prompt-modal />
    @stack('scripts')
    @vite(['resources/js/app.js'])
</body>
</html>