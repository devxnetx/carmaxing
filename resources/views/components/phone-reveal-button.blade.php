@props(['url'])

{{-- The number is not in the page. It comes from the server after the click. --}}
<button
    type="button"
    x-data="phoneReveal(@js([
        'url' => $url,
        'texts' => [
            'call' => __('messages.phone_call_hint'),
            'limit' => __('messages.phone_limit'),
            'failed' => __('messages.phone_failed'),
        ],
    ]))"
    @click="handleClick()"
    :aria-busy="loading"
    {{ $attributes->class(['inline-flex items-center justify-center']) }}
>
    <x-icon name="phone" class="mr-1 inline h-4 w-4 shrink-0" />
    <span x-text="label" aria-live="polite">{{ __('messages.phone_call_hint') }}</span>
</button>
