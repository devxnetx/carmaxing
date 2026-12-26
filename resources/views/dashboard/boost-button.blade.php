@php
    $wide = (bool) ($stack ?? false);
    $menu = (bool) ($menu ?? false);
@endphp
@if($listing->status->isPublic())
    @if($listing->activePromotion)
        <p class="{{ $menu ? 'desk-car-menu-note' : ($wide ? 'px-1 text-sm' : 'text-xs') }} font-semibold text-[var(--color-text)]">
            <span class="mr-1 inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $listing->activePromotion->safeBorderColor() }}"></span>{{ __('messages.boost_active_until', ['name' => $listing->activePromotion->plan_name, 'date' => $listing->activePromotion->ends_at?->timezone('Europe/Sofia')->format('d.m.Y')]) }}
        </p>
    @elseif(! $listing->for_parts && ! $listing->adExpired() && \App\Support\ActingProfile::canSpend())
        <button
            type="button"
            class="{{ $menu ? 'desk-car-menu-link text-brand-600' : ($wide ? 'btn-primary w-full' : 'btn-primary btn-sm') }}"
            @click="boostAction = '{{ route('listings.promote', $listing) }}'; boostOpen = true"
        >
            <x-icon name="megaphone" class="h-4 w-4" />
            {{ __('messages.boost_this_ad') }}
        </button>
    @endif
@endif
