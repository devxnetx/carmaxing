@php
    use App\Support\CookieConsent;
    use App\Support\RequestLocale;
    RequestLocale::apply(request(), ensureSession: true);
    $activeTheme = CookieConsent::fromRequest()->guestTheme(auth()->user()?->theme ?: 'light');
    $errorCode = trim($__env->yieldContent('code'));
    $links = [
        ['href' => route('home'), 'label' => __('messages.home'), 'icon' => 'home'],
        ['href' => route('search.form'), 'label' => __('messages.search'), 'icon' => 'search'],
        ['href' => route('listings.newest'), 'label' => __('messages.newest_nav'), 'icon' => 'car'],
        ['href' => route('dealers.index'), 'label' => __('messages.dealers_nav'), 'icon' => 'building'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $activeTheme === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="{{ $activeTheme === 'dark' ? '#0b0f17' : '#f4f6fa' }}">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <title>{{ __('errors.title_'.$errorCode) }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        .error-page { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--color-bg); color: var(--color-text); }
        .error-card { width: 100%; max-width: 28rem; background: var(--color-surface); border: 1px solid var(--color-border); border-radius: 14px; padding: 28px 22px 22px; text-align: center; }
        .error-brand { display: flex; align-items: center; justify-content: center; gap: 10px; }
        .error-logo { display: inline-flex; }
        .error-locale { display: inline-flex; align-items: stretch; height: 28px; overflow: hidden; border: 1px solid var(--color-border); border-radius: 999px; font-size: 12px; font-weight: 700; }
        .error-locale a { display: flex; align-items: center; padding: 0 10px; color: inherit; text-decoration: none; }
        .error-locale a.is-on { background: var(--color-brand-600); color: #fff; }
        .error-code { margin-top: 18px; font-size: 64px; font-weight: 800; line-height: 1; letter-spacing: -0.04em; color: var(--color-link); }
        .error-title { margin-top: 8px; font-size: 22px; line-height: 1.25; }
        .error-body { margin-top: 8px; font-size: 15px; line-height: 1.5; color: var(--color-text-muted); }
        .error-links { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 22px; }
        .error-link { display: flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; border: 1px solid var(--color-border); border-radius: 10px; color: inherit; font-size: 15px; font-weight: 700; text-decoration: none; }
        .error-link svg { width: 18px; height: 18px; color: var(--color-link); }
        .error-contact { margin-top: 16px; font-size: 14px; }
        .error-contact a { color: var(--color-link); font-weight: 700; text-decoration: none; }
    </style>
</head>
<body>
    <main class="error-page">
        <div class="error-card">
            <div class="error-brand">
                <a href="{{ route('home') }}" class="error-logo" aria-label="{{ config('app.name') }}">
                    <x-logo size="lg" />
                </a>
                <div class="error-locale">
                    <a href="{{ route('locale.switch', 'bg') }}" @class(['is-on' => app()->getLocale() === 'bg'])>BG</a>
                    <a href="{{ route('locale.switch', 'en') }}" @class(['is-on' => app()->getLocale() === 'en'])>EN</a>
                </div>
            </div>
            <p class="error-code">{{ $errorCode }}</p>
            <h1 class="page-title error-title">{{ __('errors.heading_'.$errorCode) }}</h1>
            <p class="error-body">{{ __('errors.body_'.$errorCode) }}</p>
            <nav class="error-links" aria-label="{{ __('errors.links') }}">
                @foreach($links as $link)
                    <a href="{{ $link['href'] }}" class="error-link">
                        <x-icon :name="$link['icon']" />
                        {{ $link['label'] }}
                    </a>
                @endforeach
            </nav>
            <p class="error-contact">
                @guest
                    <a href="{{ route('login') }}">{{ __('messages.login') }}</a>
                    ·
                @endguest
                <a href="{{ route('pages.contact') }}">{{ __('errors.contact_us') }}</a>
            </p>
        </div>
    </main>
</body>
</html>
