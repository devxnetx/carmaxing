@props(['listing', 'wide' => false])

@php
    use App\Services\ListingChat;

    $phone = $listing->contactPhone();
    $loggedIn = auth()->check();
    $owns = $loggedIn && \App\Support\ActingProfile::belongsToSeller(auth()->user(), $listing);
    $loginUrl = route('login', ['redirect' => url()->current()]);
    $sellerName = $listing->company?->name ?: __('messages.private_seller');
@endphp

<div @class([
    'grid gap-2' => $wide,
    'grid-cols-2' => $wide && $phone,
    'flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row' => ! $wide,
]) x-data="{ chatOpen: false }">
    @if($owns)
        <a href="{{ route('messages.index', ['listing' => $listing->id]) }}" @class(['btn-primary w-full', 'sm:w-auto' => ! $wide])>
            <x-icon name="send" class="h-4 w-4" />
            {{ __('messages.seller_message') }}
        </a>
    @elseif(! $loggedIn)
        <a href="{{ $loginUrl }}" @class(['btn-primary w-full', 'sm:w-auto' => ! $wide])>
            <x-icon name="send" class="h-4 w-4" />
            {{ __('messages.seller_message') }}
        </a>
    @else
        <button type="button" @click="chatOpen = true" @class(['btn-primary w-full', 'sm:w-auto' => ! $wide])>
            <x-icon name="send" class="h-4 w-4" />
            {{ __('messages.seller_message') }}
        </button>
    @endif

    @if($phone)
        @if($loggedIn)
            <x-phone-reveal-button
                :phone="$phone"
                :phone-click-url="route('listings.phone-click', $listing)"
                @class(['btn-secondary w-full', 'sm:w-auto' => ! $wide])
            />
        @else
            <a href="{{ $loginUrl }}" @class(['btn-secondary w-full', 'sm:w-auto' => ! $wide])>
                <x-icon name="phone" class="h-4 w-4" />
                {{ __('messages.phone_call_hint') }}
            </a>
        @endif
    @endif

    @if($loggedIn && ! $owns)
        <template x-teleport="body">
            <div
                x-show="chatOpen"
                x-cloak
                @keydown.escape.window="chatOpen = false"
                class="fixed inset-0 flex items-center justify-center p-4"
                style="z-index:70"
                role="dialog"
                aria-modal="true"
                aria-label="{{ __('messages.message_to', ['name' => $sellerName]) }}"
            >
                <div class="absolute inset-0 bg-black/50" @click="chatOpen = false"></div>
                <div class="relative w-full max-w-md rounded-2xl border border-[var(--color-border)] bg-[var(--color-surface)] p-6 shadow-xl" style="max-height:90vh;overflow:auto">
                    <button type="button" @click="chatOpen = false" class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-lg text-[var(--color-text-muted)]" aria-label="{{ __('messages.close') }}">
                        <x-icon name="x" class="h-4 w-4" />
                    </button>
                    <h2 class="pr-8 text-lg font-semibold">{{ __('messages.message_to', ['name' => $sellerName]) }}</h2>
                    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $listing->vehicleName() }}</p>
                    @if($listing->status?->value === 'sold')
                        <p class="mt-4 text-sm text-[var(--color-text-muted)]">{{ ListingChat::SOLD_PLACEHOLDER }}</p>
                    @else
                        <form method="POST" action="{{ route('listings.messages.start', $listing) }}" class="mt-4 space-y-3">
                            @csrf
                            <div class="flex flex-col gap-2">
                                @foreach(ListingChat::PROMPTS as $prompt => $label)
                                    <button type="submit" name="prompt" value="{{ $prompt }}" class="btn-secondary w-full justify-start text-sm">{{ $label }}</button>
                                @endforeach
                            </div>
                            <p class="text-sm text-[var(--color-text-muted)]">{{ __('messages.write_own') }}</p>
                            <textarea name="body" rows="3" class="input" maxlength="4000" placeholder="{{ __('messages.chat_placeholder') }}"></textarea>
                            <button class="btn-primary w-full" type="submit">{{ __('messages.send_message') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </template>
    @endif
</div>
