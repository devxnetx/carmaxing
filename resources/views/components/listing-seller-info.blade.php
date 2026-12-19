@props(['listing'])

@php
    $company = $listing->company;
    $rawCount = $listing->company_id ? $company?->listings_count : $listing->user?->listings_count;
    $sellerCount = $rawCount === null ? null : (int) $rawCount;
    $sellerName = $company?->name ?: __('messages.private_seller');
    $profileUrl = $company ? route('company.show', $company) : null;
    $countLabel = $sellerCount === null
        ? ''
        : number_format($sellerCount).' '.($sellerCount === 1 ? __('messages.listing_one') : __('messages.listings_count_short'));
@endphp

<div class="card listing-desktop-seller listing-desktop-only p-4">
    <div class="flex items-center gap-3">
        @if($profileUrl)
            <a href="{{ $profileUrl }}" class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[var(--color-surface-3)] text-[var(--color-text-muted)]">
        @else
            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[var(--color-surface-3)] text-[var(--color-text-muted)]">
        @endif
            @if($company?->logoUrl())
                <img src="{{ $company->logoUrl() }}" alt="" class="h-full w-full object-cover">
            @else
                <x-icon :name="$company ? 'building' : 'user'" class="h-6 w-6" />
            @endif
        @if($profileUrl)
            </a>
        @else
            </div>
        @endif

        <div class="min-w-0 flex-1">
            @if($profileUrl)
                <a href="{{ $profileUrl }}" class="block truncate font-bold hover:text-brand-600">{{ $sellerName }}</a>
            @else
                <div class="truncate font-bold">{{ $sellerName }}</div>
            @endif
            @if($countLabel !== '')
                <div class="mt-0.5 truncate text-sm text-[var(--color-text-muted)]">{{ $countLabel }}</div>
            @endif
        </div>

        @if($profileUrl)
            <a href="{{ $profileUrl }}" class="btn-secondary shrink-0 px-3 py-2 text-xs">{{ __('messages.visit_profile') }}</a>
        @endif
    </div>

    <div class="listing-desktop-seller-actions mt-4">
        <x-listing-seller-actions :listing="$listing" wide />
    </div>
</div>