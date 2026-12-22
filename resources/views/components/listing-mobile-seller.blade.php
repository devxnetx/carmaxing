@props(['listing'])

@php
    $company = $listing->company;
    $rawCount = $listing->company_id ? $company?->listings_count : $listing->user?->listings_count;
    $sellerCount = $rawCount === null ? null : (int) $rawCount;
    $sellerName = $company?->name ?: __('messages.private_seller');
    $phone = $listing->contactPhone();
    $owns = \App\Support\ActingProfile::managesListing(auth()->user(), $listing);
    $loggedIn = auth()->check();
    $profileUrl = $company ? route('company.show', $company) : null;
    $loginUrl = route('login', ['redirect' => url()->current()]);
    $countLabel = $sellerCount === null
        ? ''
        : number_format($sellerCount).' '.($sellerCount === 1 ? __('messages.listing_one') : __('messages.listings_count_short'));
@endphp

<div class="listing-seller-bar listing-mobile-only no-print" x-data="{ chatOpen: false }" style="order:1">
    <style>
        .listing-seller-bar-row { display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: var(--color-surface); border-bottom: 1px solid var(--color-border); }
        .listing-seller-id { display: flex; min-width: 0; flex: 1; align-items: center; gap: 10px; color: inherit; text-decoration: none; }
        .listing-seller-text { min-width: 0; flex: 1; }
        .listing-seller-avatar { width: 40px; height: 40px; border-radius: 8px; object-fit: cover; background: var(--color-surface-3); display: flex; align-items: center; justify-content: center; flex: none; color: var(--color-text-muted); overflow: hidden; }
        .listing-seller-name { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 16px; font-weight: 700; line-height: 1.2; }
        .listing-seller-count { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 2px; font-size: 13px; color: var(--color-text-muted); }
        .listing-seller-actions { display: flex; flex: none; align-items: center; gap: 6px; }
        .listing-seller-btn { display: inline-flex; align-items: center; gap: 4px; border: 1px solid var(--color-brand-600); border-radius: 0; padding: 7px 8px; font-size: 13px; font-weight: 700; line-height: 1; white-space: nowrap; text-decoration: none; }
        .listing-seller-btn svg { width: 14px; height: 14px; }
        .listing-seller-btn.call { background: var(--color-surface); color: var(--color-brand-600); }
        .listing-seller-btn.message { background: var(--color-brand-600); color: #fff; }
    </style>
    <div class="listing-seller-bar-row">
        @if($profileUrl)
            <a href="{{ $profileUrl }}" class="listing-seller-id">
        @else
            <div class="listing-seller-id">
        @endif
            @if($company?->logoUrl())
                <img src="{{ $company->logoUrl() }}" alt="" class="listing-seller-avatar">
            @else
                <span class="listing-seller-avatar">
                    <x-icon :name="$company ? 'building' : 'user'" class="h-5 w-5" />
                </span>
            @endif
            <span class="listing-seller-text">
                <span class="listing-seller-name">{{ $sellerName }}</span>
                @if($countLabel !== '')
                    <span class="listing-seller-count">{{ $countLabel }}</span>
                @endif
            </span>
        @if($profileUrl)
            </a>
        @else
            </div>
        @endif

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
    </div>

    <template x-teleport="body">
        <div
            x-show="chatOpen"
            x-cloak
            @keydown.escape.window="chatOpen = false"
            class="fixed inset-0 flex items-end justify-center p-4"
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
