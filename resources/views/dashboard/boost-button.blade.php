@if($listing->status->isPublic())
    @if($listing->activePromotion)
        <span class="text-xs font-medium" style="color: {{ $listing->activePromotion->safeBorderColor() }}">
            {{ __('messages.boost_active_until', ['name' => $listing->activePromotion->plan_name, 'date' => $listing->activePromotion->ends_at?->format('d.m.Y')]) }}
        </span>
    @else
        <button
            type="button"
            class="rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-bold tracking-wide text-amber-300"
            @click="boostAction = '{{ route('listings.promote', $listing) }}'; boostOpen = true"
        >{{ __('messages.boost_this_ad') }}</button>
    @endif
@endif
