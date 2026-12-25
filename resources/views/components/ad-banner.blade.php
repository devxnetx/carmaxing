@props([
    'spot' => null,
    'campaign' => null,
    'span' => false,
    'desktopOnly' => false,
])

@php
    use App\Services\Ads\AdCampaignSelector;
    use App\Services\Ads\AdSense;
    use App\Support\CookieConsent;
    use App\Support\Device;

    $mobile = Device::isMobile();
    $campaign = $campaign ?? ($spot ? app(AdCampaignSelector::class)->show($spot) : null);
    $image = $campaign?->imageUrl($mobile);
    $adsense = null;

    if (! $campaign && $spot && (! $mobile || $spot->hasMobile()) && CookieConsent::fromRequest()->allows('marketing')) {
        $adsense = app(AdSense::class)->unit($spot, $mobile);
    }
@endphp

@if(($campaign && $image) || $adsense)
    @if($desktopOnly)
        <style>.ad-desktop-only{display:none}@media (min-width:1024px){.ad-desktop-only{display:block}}</style>
    @endif
    <div @if($span) style="grid-column: 1 / -1" @endif {{ $attributes->class([$desktopOnly ? 'ad-desktop-only mb-4' : 'mb-4']) }}>
        @if($campaign && $image)
            <a href="{{ route('ads.click', $campaign) }}" target="_blank" rel="sponsored noopener noreferrer" class="block">
                <img
                    src="{{ $image }}"
                    alt="{{ $campaign->name }}"
                    width="{{ $mobile ? $campaign->spot->mobileWidth() : $campaign->spot->desktopWidth() }}"
                    height="{{ $mobile ? $campaign->spot->mobileHeight() : $campaign->spot->desktopHeight() }}"
                    style="display:block;max-width:100%;height:auto;margin-inline:auto"
                >
            </a>
        @else
            <div
                data-adsense-client="{{ $adsense['client'] }}"
                data-adsense-slot="{{ $adsense['slot'] }}"
                data-adsense-width="{{ $adsense['width'] }}"
                data-adsense-height="{{ $adsense['height'] }}"
                style="width:{{ $adsense['width'] }}px;max-width:100%;height:{{ $adsense['height'] }}px;margin-inline:auto"
            ></div>
        @endif
        <p class="mt-1 text-center text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('ads.sponsored') }}</p>
    </div>
@endif
