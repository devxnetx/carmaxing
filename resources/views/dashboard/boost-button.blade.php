@php
    $wide = (bool) ($stack ?? false);
    $menu = (bool) ($menu ?? false);
@endphp
@if($listing->status->isPublic())
    @if($listing->activePromotion)
        <p class="{{ $menu ? 'desk-car-menu-note' : ($wide ? 'px-1 text-sm' : 'text-xs') }} font-semibold" style="color: {{ $listing->activePromotion->safeBorderColor() }}">
            {{ __('messages.boost_active_until', ['name' => $listing->activePromotion->plan_name, 'date' => $listing->activePromotion->ends_at?->format('d.m.Y')]) }}
        </p>
    @elseif(\App\Support\ActingProfile::companyMenu())
        <button
            type="button"
            class="{{ $menu ? 'desk-car-menu-link text-brand-600' : ($wide ? 'btn-primary w-full' : 'btn-primary px-3 py-1.5 text-xs') }}"
            @click="boostAction = '{{ route('listings.promote', $listing) }}'; boostOpen = true"
        >
            <x-icon name="megaphone" class="h-4 w-4" />
            {{ __('messages.boost_this_ad') }}
        </button>
    @endif
@endif
