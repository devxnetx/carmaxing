@props(['listing'])

@php
    $viewer = auth()->user();
    $owns = $viewer && \App\Support\ActingProfile::belongsToSeller($viewer, $listing);
@endphp

<div class="card p-5">
    <h2 class="section-title">{{ __('messages.seller_message') }}</h2>
    @if(! $viewer)
        <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.chat_login_hint') }}</p>
        <a href="{{ route('login') }}" class="btn-primary mt-3 inline-flex">{{ __('messages.login') }}</a>
    @elseif($owns)
        <a href="{{ route('messages.index', ['listing' => $listing->id]) }}" class="btn-secondary mt-3 inline-flex">{{ __('messages.chat_listing_messages') }}</a>
    @elseif($listing->status?->value === 'sold')
        <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.chat_sold') }}</p>
    @else
        <form method="POST" action="{{ route('listings.messages.start', $listing) }}" class="mt-3 space-y-3">
            @csrf
            <div class="flex flex-wrap gap-2">
                @foreach(\App\Services\ListingChat::prompts() as $prompt => $label)
                    <button type="submit" name="prompt" value="{{ $prompt }}" class="btn-secondary">{{ $label }}</button>
                @endforeach
            </div>
            <textarea name="body" rows="3" class="input" maxlength="4000" placeholder="{{ __('messages.chat_write_own') }}"></textarea>
            <button class="btn-primary" type="submit">{{ __('messages.send_message') }}</button>
        </form>
    @endif
</div>
