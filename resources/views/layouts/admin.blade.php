@php
    use App\Support\CookieConsent;
    $cookieConsent = CookieConsent::fromRequest();
    $activeTheme = $cookieConsent->guestTheme(auth()->user()?->theme ?: 'light');
    $adminHeading = __('admin.title');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ $activeTheme === 'dark' ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $adminHeading) — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .admin-frame{display:flex;min-height:100vh;align-items:stretch}
        .admin-sidebar{flex:0 0 16rem;width:16rem;background:var(--color-surface);border-right:1px solid var(--color-border)}
        .admin-sidebar-col{position:sticky;top:0;display:flex;height:100vh;max-height:100vh;flex-direction:column}
        .admin-sidebar-col nav{flex:1 1 auto;min-height:0;overflow:auto;display:flex;flex-direction:column;gap:.25rem}
        .admin-main{display:flex;min-width:0;flex:1 1 auto;flex-direction:column}
        .admin-main main{width:100%;min-width:0;flex:1 1 auto;padding:1.5rem 1rem}
        @media (min-width:1024px){
            .admin-main main{padding:2rem}
        }
        @media (max-width:1023px){
            .admin-frame{flex-direction:column}
            .admin-sidebar{flex:none;width:100%;border-right:0;border-bottom:1px solid var(--color-border)}
            .admin-sidebar-col{position:static;height:auto;max-height:40vh}
        }
    </style>
</head>
<body class="min-h-screen bg-[var(--color-bg)] text-[var(--color-text)]">
    <div class="admin-frame">
        <aside class="admin-sidebar">
            <div class="admin-sidebar-col">
                <div class="flex items-center justify-between gap-3 border-b border-[var(--color-border)] px-5 py-4">
                    <div class="min-w-0">
                        <a href="{{ route('admin.dashboard') }}" class="text-lg font-bold text-brand-600">{{ $adminHeading }}</a>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ config('app.name') }}</p>
                    </div>
                    <x-theme-switch />
                </div>
                <nav class="p-3">
                    <x-admin-nav />
                </nav>
                <script>
                    // Keeps the open page visible in the long menu.
                    (() => {
                        const nav = document.currentScript.previousElementSibling;
                        const active = nav.querySelector('.bg-brand-600');
                        if (active) nav.scrollTop = active.offsetTop - nav.offsetTop - nav.clientHeight / 2;
                    })();
                </script>
                <div class="border-t border-[var(--color-border)] p-4">
                    <a href="{{ route('home') }}" class="btn-secondary w-full text-sm">
                        <x-icon name="home" class="h-4 w-4" />
                        {{ __('admin.back_to_site') }}
                    </a>
                </div>
            </div>
        </aside>

        <div class="admin-main">
            <x-flash-toasts />

            <main>
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>