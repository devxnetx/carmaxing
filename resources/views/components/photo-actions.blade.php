@props(['listing', 'favorited' => false])

<div class="listing-card-actions">
    <div x-data="compareButton('{{ $listing->slug }}', '{{ route('compare.add', $listing) }}')">
        <button
            type="button"
            @click.prevent.stop="add()"
            :disabled="loading"
            class="listing-card-action-btn"
            title="{{ __('messages.compare_add') }}"
            aria-label="{{ __('messages.compare_add') }}"
        >
            <x-icon name="compare" class="h-4 w-4" />
        </button>
    </div>
    <div x-data="favoriteButton('{{ route('listings.favorite', $listing) }}', {{ $favorited ? 'true' : 'false' }}, {{ auth()->check() ? 'true' : 'false' }}, '{{ route('login') }}')">
        <button
            type="button"
            @click.prevent.stop="toggle()"
            :disabled="loading"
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
