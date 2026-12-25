@props(['listing'])

@php
    $phone = $listing->contactPhone();
    $owns = \App\Support\ActingProfile::managesListing(auth()->user(), $listing);
    $loggedIn = auth()->check();
    $loginUrl = route('login', ['redirect' => url()->current()]);
@endphp

<div class="listing-seller-bar listing-mobile-only no-print" x-data="{ chatOpen: false }">
    <style>
        @media (max-width: 1023px) {
            :root:has(.listing-seller-bar) { --phone-nav-space: calc(69px + env(safe-area-inset-bottom, 0px)); }
            .phone-nav { display: none !important; }
            .listing-seller-bar {
                position: fixed;
                right: 0;
                bottom: 0;
                left: 0;
                z-index: 40;
                border-top: 1px solid var(--color-border);
                background: var(--color-surface);
                padding: 10px 16px calc(10px + env(safe-area-inset-bottom, 0px));
            }
        }
        .listing-seller-actions { display: grid; grid-auto-columns: minmax(0, 1fr); grid-auto-flow: column; gap: 8px; }
        .listing-seller-btn { display: flex; min-width: 0; height: 48px; align-items: center; justify-content: center; gap: 8px; border: 1px solid var(--color-brand-600); border-radius: 10px; padding: 0 8px; font-size: 15px; font-weight: 700; line-height: 1; white-space: nowrap; }
        .listing-seller-btn svg { width: 18px; height: 18px; }
        .listing-seller-btn.call { border-color: var(--color-control-border); background: var(--color-surface); color: var(--color-text); }
        .listing-seller-btn.message { background: var(--color-brand-600); color: #fff; }
    </style>
    <div class="listing-seller-actions">
        @if($phone)
            @if($loggedIn)
                @php
                    $tel = $phone;
                    $display = \App\Support\PhoneNumber::formatForDisplay($phone);
                @endphp
                <button
                    type="button"
                    x-data="{ revealed: false }"
                    @click="if (!revealed) { revealed = true; return } window.trackPhoneClick(@js(route('listings.phone-click', $listing))); window.location.href = 'tel:' + @js($tel)"
                    class="listing-seller-btn call"
                    :aria-label="revealed ? @js($display) : @js(__('messages.phone_call_hint'))"
                >
                    <x-icon name="phone" />
                    <span x-text="revealed ? @js($display) : @js(__('messages.phone_call_hint'))">{{ __('messages.phone_call_hint') }}</span>
                </button>
            @else
                <a href="{{ $loginUrl }}" class="listing-seller-btn call">
                    <x-icon name="phone" />
                    {{ __('messages.phone_call_hint') }}
                </a>
            @endif
        @endif
        @if($owns)
            <a href="{{ route('messages.index', ['listing' => $listing->id]) }}" class="listing-seller-btn message">
                <x-icon name="send" />
                {{ __('messages.seller_message') }}
            </a>
        @elseif(! $loggedIn)
            <a href="{{ $loginUrl }}" class="listing-seller-btn message">
                <x-icon name="send" />
                {{ __('messages.seller_message') }}
            </a>
        @else
            <button type="button" @click="chatOpen = true" class="listing-seller-btn message">
                <x-icon name="send" />
                {{ __('messages.seller_message') }}
            </button>
        @endif
    </div>

    <template x-teleport="body">
        <div
            x-show="chatOpen"
            x-cloak
            @keydown.escape.window="chatOpen = false"
            class="fixed inset-0 flex items-center justify-center p-4"
            style="z-index:70"
            role="dialog"
            aria-modal="true"
        >
            <div class="absolute inset-0 bg-black/50" @click="chatOpen = false"></div>
            <div class="relative w-full max-w-md" style="max-height:90vh;overflow:auto">
                <button type="button" @click="chatOpen = false" class="absolute right-3 top-3 z-10 flex h-8 w-8 items-center justify-center rounded-lg text-[var(--color-text-muted)]" aria-label="{{ __('messages.close') }}">
                    <x-icon name="x" class="h-4 w-4" />
                </button>
                <x-listing-chat :listing="$listing" />
            </div>
        </div>
    </template>
</div>
