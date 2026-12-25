@props(['listing'])

@php
    $company = $listing->company;
    $rawCount = $listing->company_id ? $company?->listings_count : $listing->user?->listings_count;
    $sellerCount = $rawCount === null ? null : (int) $rawCount;
    $sellerName = $company?->name ?: __('messages.private_seller');
    $trust = app(\App\Services\DealerTrust::class)->forCompany($company);
    $profileUrl = $company ? route('company.show', $company) : null;
    $countLabel = $sellerCount === null
        ? ''
        : number_format($sellerCount).' '.($sellerCount === 1 ? __('messages.listing_one') : __('messages.listings_count_short'));
@endphp

<div class="card listing-seller-card p-4 sm:p-5">
    <div class="flex items-center gap-3">
        @if($profileUrl)
            <a href="{{ $profileUrl }}" class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[var(--color-accent-soft)] text-brand-600" aria-label="{{ $sellerName }}">
        @else
            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-[var(--color-accent-soft)] text-brand-600">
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
            @if($company || $countLabel !== '')
                <div class="mt-0.5 truncate text-sm text-[var(--color-text-muted)]">{{ implode(' · ', array_filter([$company ? __('messages.dealer_seller') : null, $countLabel])) }}</div>
            @endif
        </div>

        @if($profileUrl)
            <a href="{{ $profileUrl }}" class="btn-secondary btn-sm shrink-0">{{ __('messages.visit_profile') }}</a>
        @endif
    </div>

    @if($company?->isVerifiedDealer() || $trust)
        <div class="mt-3 space-y-2 text-[0.8125rem] leading-[1.125rem]">
            @if($company->isVerifiedDealer())
                <x-verified-badge :company="$company" />
            @endif
            @if($trust)
                <p class="flex items-start gap-2 text-[var(--color-text-muted)]"><x-icon name="clock" class="h-4 w-4" />{{ __('messages.dealer_reply_rate', ['rate' => $trust['reply_rate']]) }}</p>
            @endif
        </div>
    @endif
</div>
