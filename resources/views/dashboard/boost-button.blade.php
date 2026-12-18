@php
    $wide = $stack ?? false;
    $button = $wide
        ? 'btn w-full justify-start'
        : 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold';
@endphp
@if($listing->status->isPublic())
    @if($listing->activePromotion)
        <span class="{{ $button }} border" style="border-color: {{ $listing->activePromotion->safeBorderColor() }}; color: {{ $listing->activePromotion->safeBorderColor() }}">
            <x-icon name="megaphone" class="h-4 w-4" />
            {{ __('messages.boost_active_until', ['name' => $listing->activePromotion->plan_name, 'date' => $listing->activePromotion->ends_at?->format('d.m.Y')]) }}
        </span>
    @else
        <button
            type="button"
            class="{{ $button }} bg-neutral-900 text-amber-300 hover:bg-neutral-800"
            @click="boostAction = '{{ route('listings.promote', $listing) }}'; boostOpen = true"
        >
            <x-icon name="megaphone" class="h-4 w-4" />
            {{ __('messages.boost_this_ad') }}
        </button>
    @endif
@endif
