@props(['company'])

@php
    $listingsCount = (int) ($company->published_listings_count ?? 0);
    $location = $company->locationLabel();
@endphp

<article class="dealer-card card">
    <a href="{{ route('company.show', $company) }}">
        <span class="dealer-logo h-14 w-14 text-lg">
            @if($company->logoUrl())
                <img src="{{ $company->logoUrl() }}" alt="">
            @else
                {{ \App\Support\Initials::from($company->name) }}
            @endif
        </span>

        <span class="min-w-0 flex-1">
            <span class="flex items-center justify-between gap-3">
                <strong class="truncate text-base">{{ $company->name }}</strong>
                <x-icon name="chevron-right" class="h-4 w-4 text-[var(--color-text-muted)]" />
            </span>
            <x-verified-badge :company="$company" class="mt-1" />
            <span class="mt-1.5 flex items-center justify-between gap-3 text-[0.8125rem] leading-[1.125rem] text-[var(--color-text-muted)]">
                <span class="truncate">{{ $location ?: '—' }}</span>
                <span class="shrink-0">{{ trans_choice('messages.dealer_listings_count', $listingsCount, ['count' => number_format($listingsCount)]) }}</span>
            </span>
        </span>
    </a>
</article>
