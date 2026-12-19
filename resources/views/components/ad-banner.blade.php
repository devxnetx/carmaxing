@props([
    'spot' => null,
    'campaign' => null,
    'span' => false,
    'desktopOnly' => false,
])

@php
    $campaign = $campaign ?? ($spot ? app(\App\Services\Ads\AdCampaignSelector::class)->show($spot) : null);
    $mobile = $campaign ? \App\Support\Device::isMobile() : false;
    $image = $campaign?->imageUrl($mobile);
@endphp

@if($campaign && $image)
    @if($desktopOnly)
        <style>.ad-desktop-only{display:none}@media (min-width:1024px){.ad-desktop-only{display:block}}</style>
    @endif
    <div @if($span) style="grid-column: 1 / -1" @endif {{ $attributes->class([$desktopOnly ? 'ad-desktop-only mb-4' : 'mb-4']) }}>
        <a href="{{ $campaign->link }}" target="_blank" rel="sponsored noopener noreferrer" class="block">
            <img
                src="{{ $image }}"
                alt="{{ $campaign->name }}"
                width="{{ $mobile ? $campaign->spot->mobileWidth() : $campaign->spot->desktopWidth() }}"
                height="{{ $mobile ? $campaign->spot->mobileHeight() : $campaign->spot->desktopHeight() }}"
                style="display:block;max-width:100%;height:auto;margin-inline:auto"
            >
        </a>
        <p class="mt-1 text-center text-xs text-[var(--color-text-muted)]">{{ __('ads.sponsored') }}</p>
    </div>
@endif
