@if($listing)
    <a href="{{ $listing->status->isPublic() ? route('listings.show', $listing) : route('admin.listings.edit', $listing) }}" class="font-medium text-brand-600 hover:underline">
        {{ $listing->title ?: $listing->vehicleName() }}
    </a>
@else
    <span class="text-[var(--color-text-muted)]">—</span>
@endif
