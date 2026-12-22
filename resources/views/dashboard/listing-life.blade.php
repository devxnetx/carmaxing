@php
    $wide = $stack ?? false;
    $buttonClass = $wide
        ? 'btn-secondary w-full justify-start'
        : 'inline-flex items-center gap-1.5 rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-1.5 text-xs font-semibold hover:bg-[var(--color-surface-3)]';
@endphp
<div class="{{ $wide ? 'flex flex-col gap-2' : 'flex flex-wrap items-center justify-end gap-2' }}">
    @if($listing->expires_at)
        <p class="{{ $wide ? 'text-sm' : 'w-full text-right text-xs' }} text-[var(--color-text-muted)]">
            {{ __('messages.ad_expires', ['date' => $listing->expires_at->timezone('Europe/Sofia')->format('d.m.Y')]) }}
        </p>
    @endif
    @if($listing->status !== \App\Enums\ListingStatus::Sold && $listing->expires_at)
        @if(! $listing->free_renewal_used)
            <form method="POST" action="{{ route('listings.renew', $listing) }}">
                @csrf
                <button type="submit" class="{{ $buttonClass }}">{{ __('messages.renew_free') }}</button>
            </form>
        @elseif(\App\Support\ActingProfile::companyMenu())
            <form method="POST" action="{{ route('listings.renew', $listing) }}">
                @csrf
                <button type="submit" class="{{ $buttonClass }}">{{ __('messages.renew_paid', ['price' => $renewalPrice]) }}</button>
            </form>
        @elseif($listing->adExpired())
            <p class="{{ $wide ? 'text-sm' : 'text-xs' }} text-[var(--color-text-muted)]">{{ __('messages.listing_renewal_company_only') }}</p>
        @endif
    @endif
    @if(\App\Support\ActingProfile::companyMenu() && $listing->status->isPublic() && ! $listing->adExpired())
        <form method="POST" action="{{ route('listings.bump', $listing) }}">
            @csrf
            <button type="submit" class="{{ $buttonClass }}">{{ __('messages.bump_ad', ['price' => $bumpPrice]) }}</button>
        </form>
    @endif
</div>
