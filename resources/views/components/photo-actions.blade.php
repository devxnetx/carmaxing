@props(['listing', 'favorited' => false])

<div class="listing-card-actions">
    @unless($listing->for_parts)
    <div x-data="compareButton({{ $listing->id }}, '{{ route('compare.add', $listing) }}', '{{ route('compare.remove', $listing) }}')">
        <button
            type="button"
            @click.prevent.stop="toggle()"
            class="listing-card-action-btn"
            :class="compared ? 'listing-card-action-btn-compared' : ''"
            title="{{ __('messages.compare_add') }}"
            aria-label="{{ __('messages.compare_add') }}"
            :title="compared ? @js(__('messages.compare_remove')) : @js(__('messages.compare_add'))"
            :aria-label="compared ? @js(__('messages.compare_remove')) : @js(__('messages.compare_add'))"
        >
            <x-icon name="compare" class="h-4 w-4" />
        </button>
    </div>
    @endunless
    <div x-data="favoriteButton('{{ route('listings.favorite', $listing) }}', {{ $favorited ? 'true' : 'false' }}, {{ auth()->check() ? 'true' : 'false' }}, '{{ route('login') }}')">
        <button
            type="button"
            @click.prevent.stop="toggle()"
            class="listing-card-action-btn"
            :class="favorited ? 'listing-card-action-btn-favorited' : ''"
            title="{{ $favorited ? __('messages.remove_from_favorites') : __('messages.add_to_favorites') }}"
            aria-label="{{ $favorited ? __('messages.remove_from_favorites') : __('messages.add_to_favorites') }}"
            :title="favorited ? @js(__('messages.remove_from_favorites')) : @js(__('messages.add_to_favorites'))"
            :aria-label="favorited ? @js(__('messages.remove_from_favorites')) : @js(__('messages.add_to_favorites'))"
        >
            <x-icon name="heart" variant="solid" class="h-4 w-4" x-show="favorited" x-cloak />
            <x-icon name="heart" class="h-4 w-4" x-show="!favorited" />
        </button>
    </div>
</div>
