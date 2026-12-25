@php
    $themeNow = \App\Support\CookieConsent::fromRequest()->guestTheme(auth()->user()?->theme ?: 'light');
@endphp
<button
    type="button"
    x-data="themeToggle(@js(auth()->check() ? route('theme.update') : null))"
    @click="toggle()"
    role="switch"
    :aria-checked="theme === 'dark'"
    aria-label="{{ $themeNow === 'dark' ? __('messages.theme_light') : __('messages.theme_dark') }}"
    :aria-label="theme === 'dark' ? @js(__('messages.theme_light')) : @js(__('messages.theme_dark'))"
    class="relative inline-flex h-7 w-12 shrink-0 items-center rounded-full border border-[var(--color-border)] bg-[var(--color-surface-3)] transition-colors"
    :class="theme === 'dark' ? 'border-brand-600 bg-brand-600' : ''"
>
    <span
        class="inline-block h-5 w-5 rounded-full bg-white shadow transition-transform"
        :class="theme === 'dark' ? 'translate-x-6' : 'translate-x-0.5'"
    ></span>
</button>
