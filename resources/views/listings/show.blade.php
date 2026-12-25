@extends('layouts.app')

@php
    use App\Support\HtmlToPlainText;
    use App\Support\ListingPresenter;

    $descriptionText = HtmlToPlainText::sanitize($listing->description);
    $descriptionHtml = \App\Support\RichText::sanitize($listing->description);
@endphp

@section('title', __('messages.seo_listing_title', [
    'vehicle' => $listing->composeDisplayTitle(),
    'app' => config('app.name'),
]))
@section('meta_description', Str::limit(
    $descriptionText ?? ListingPresenter::specLine($listing).' — '.$listing->composeDisplayTitle(),
    160,
))
@section('canonical', route('listings.show', $listing))
@section('meta_image', $listing->images->first()?->url('large') ?? url('/apple-touch-icon.png'))
@section('meta_image_alt', $listing->composeDisplayTitle())
@section('meta_type', 'article')

@if($listing->status->isInactive())
    @push('meta')
        <meta name="robots" content="noindex, nofollow">
    @endpush
@endif

@push('jsonld')
    <x-seo.breadcrumb-jsonld :items="[
        ['name' => __('messages.home'), 'url' => route('home')],
        ['name' => $listing->brandLabel(), 'url' => route('search', ['brand_id' => $listing->brand_id])],
        ['name' => $listing->breadcrumbModelName(), 'url' => route('search', ['brand_id' => $listing->brand_id, 'model_id' => $listing->model_id])],
        ['name' => $listing->breadcrumbAdName(), 'url' => route('listings.show', $listing)],
    ]" />
    <x-seo.listing-jsonld :listing="$listing" />
@endpush

@section('content')
<div class="listing-page mx-auto max-w-7xl px-4 py-5 lg:py-8">
    <x-listing-print-header
        :listing="$listing"
        :latest-price-change="$latestPriceChange"
        :market-estimate="$marketEstimate"
    />

    <x-breadcrumbs class="listing-desktop-only no-print mb-4" :items="[
        ['name' => __('messages.home'), 'url' => route('home')],
        ['name' => $listing->brandLabel(), 'url' => route('search', ['brand_id' => $listing->brand_id])],
        ['name' => $listing->breadcrumbModelName(), 'url' => route('search', ['brand_id' => $listing->brand_id, 'model_id' => $listing->model_id])],
        ['name' => $listing->breadcrumbAdName()],
    ]" />

    @if($listing->status->isInactive())
        <div class="no-print notice-warn mb-4">
            {{ __('messages.listing_archived_banner') }}
        </div>
    @endif

    <style>
        .listing-stack { display: flex; flex-direction: column; gap: 1.5rem; }
        .listing-stack > .listing-main,
        .listing-stack > .listing-side { display: contents; }
        .listing-mobile-only { display: block; }
        .listing-desktop-only { display: none; }
        .listing-related { margin-top: 1.5rem; }
        .auction-accept {
            gap: 4px;
            padding: 3px 8px;
            font-size: 12px;
            line-height: 1.2;
            min-height: 32px;
            border-color: var(--color-good);
            color: var(--color-good);
        }
        @media (max-width: 1023px) {
            .listing-page { padding-top: 0; }
            .listing-stack { gap: 1rem; }
            .listing-gallery-slot { margin-right: -1rem; margin-left: -1rem; }
            .listing-gallery { border-width: 0 0 1px; border-radius: 0; }
            .listing-gallery-labels { top: auto; bottom: 0.625rem; }
        }
        @media (min-width: 1024px) {
            .listing-stack {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(0, 25rem);
                gap: 1.25rem;
                align-items: start;
            }
            .listing-stack > .listing-main,
            .listing-stack > .listing-side { display: block; min-width: 0; }
            .listing-main { grid-column: 1; }
            .listing-main > * + * { margin-top: 1.25rem; }
            .listing-side { grid-column: 2; grid-row: 1; position: sticky; top: 5rem; align-self: start; }
            .listing-related { margin-top: 2rem; }
            .listing-mobile-only { display: none; }
            .listing-desktop-only { display: block; }
        }
        .listing-description.is-clamped { position: relative; max-height: 9rem; overflow: hidden; }
        .listing-description.is-clamped::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            height: 2.75rem;
            background: linear-gradient(to bottom, transparent, var(--color-surface));
            pointer-events: none;
        }
        .listing-description.is-open { max-height: none; overflow: visible; }
        .listing-description.is-open::after { display: none; }
        .listing-description-more {
            margin-top: 0.75rem;
            padding: 0;
            border: 0;
            background: none;
            cursor: pointer;
            font-size: 0.875rem;
            font-weight: 700;
            color: var(--color-link);
        }
        @media print {
            .listing-description.is-clamped { max-height: none; overflow: visible; }
            .listing-description.is-clamped::after,
            .listing-description-more { display: none !important; }
        }
    </style>
    <div class="listing-stack">
        <x-listing-mobile-seller :listing="$listing" />
        <div class="listing-main">
            <div class="listing-gallery-slot" style="order:2">
            <x-listing-gallery :listing="$listing" />
            </div>

            @php $videoEmbed = \App\Services\VideoLink::embed($listing->video_url); @endphp
            @if($videoEmbed || $listing->vr_url)
                <div class="space-y-3" style="order:3">
                    @if($listing->vr_url)
                        <a href="{{ $listing->vr_url }}" class="btn-secondary" target="_blank" rel="noopener"><x-icon name="globe" class="h-4 w-4" /> 360°</a>
                    @endif
                    @if($videoEmbed)
                        <div class="aspect-video overflow-hidden rounded-[0.875rem] bg-black">
                            <iframe src="{{ $videoEmbed }}" class="h-full w-full" title="{{ __('messages.has_video') }}" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
                        </div>
                    @endif
                </div>
            @endif

            @php
                $highlightSpecs = [
                    __('messages.year') => $listing->year,
                    __('messages.mileage') => $listing->mileage ? number_format($listing->mileage).' '.__('messages.km') : null,
                    __('messages.fuel_type') => ListingPresenter::fuelLabel($listing->fuel_type),
                    __('messages.transmission') => ListingPresenter::transmissionLabel($listing->transmission),
                    __('messages.power') => $listing->engine_power_hp ? $listing->engine_power_hp.' '.__('messages.hp') : null,
                    __('messages.displacement') => $listing->engine_displacement_cc ? number_format($listing->engine_displacement_cc).' '.__('messages.cc') : null,
                    __('messages.euro_standard') => ListingPresenter::euroLabel($listing->euro_standard),
                    __('messages.color') => $listing->color_exterior,
                ];
                $basicSpecs = [
                    __('messages.brand') => $listing->brandLabel(),
                    __('messages.model') => $listing->modelLabel(),
                    __('messages.year') => $listing->year,
                    __('messages.location') => $listing->locationLabel(),
                    __('messages.mileage') => $listing->mileage ? number_format($listing->mileage).' '.__('messages.km') : null,
                    __('messages.fuel_type') => ListingPresenter::fuelLabel($listing->fuel_type),
                    __('messages.power') => $listing->engine_power_hp ? $listing->engine_power_hp.' '.__('messages.hp') : null,
                    __('messages.displacement') => $listing->engine_displacement_cc ? number_format($listing->engine_displacement_cc).' '.__('messages.cc') : null,
                    __('messages.transmission') => ListingPresenter::transmissionLabel($listing->transmission),
                    __('messages.drivetrain') => ListingPresenter::drivetrainLabel($listing->drivetrain),
                    __('messages.body_type') => ListingPresenter::bodyLabel($listing->body_type),
                ];
                $detailSpecs = [
                    __('messages.color') => $listing->color_exterior,
                    __('messages.interior') => $listing->color_interior,
                    __('messages.doors') => $listing->doors,
                    __('messages.seats') => $listing->seats,
                    __('messages.euro_standard') => ListingPresenter::euroLabel($listing->euro_standard),
                    __('messages.registration_type') => ListingPresenter::registrationLabel($listing->registration_type),
                    __('messages.condition') => $listing->condition === 'new' ? __('messages.condition_new') : ($listing->condition === 'used' ? __('messages.condition_used') : null),
                    __('messages.vin') => $listing->vin,
                    __('messages.wltp_consumption') => $listing->wltp_consumption ? $listing->wltp_consumption.' '.__('messages.consumption_unit') : null,
                    __('messages.battery_capacity') => $listing->battery_capacity_kwh ? $listing->battery_capacity_kwh.' kWh' : null,
                    __('messages.warranty') => $listing->warranty_until?->format('d.m.Y'),
                    __('messages.first_registration') => $listing->first_registration_date?->format('d.m.Y'),
                ];
            @endphp

            <dl class="spec-tiles card" style="order:5">
                @foreach($highlightSpecs as $label => $value)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd>{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>

            <div class="card p-4 sm:p-5" style="order:6">
                <h2 class="section-title">{{ __('messages.technical_data') }}</h2>
                <div class="tech-data">
                    <div>
                        <h3>{{ __('messages.basic_data') }}</h3>
                        <dl class="spec-list">
                            @foreach($basicSpecs as $label => $value)
                                @if(filled($value))
                                    <div>
                                        <dt>{{ $label }}</dt>
                                        <dd>{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                    <div>
                        <h3>{{ __('messages.specifications') }}</h3>
                        <dl class="spec-list">
                            @foreach($detailSpecs as $label => $value)
                                @if(filled($value))
                                    <div>
                                        <dt>{{ $label }}</dt>
                                        <dd>{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                </div>
            </div>
            <style>
                .tech-data { display: grid; gap: 1.5rem; margin-top: 1rem; }
                .tech-data h3 { margin-bottom: 0.25rem; color: var(--color-text-muted); font-size: 0.8125rem; font-weight: 600; }
                .tech-data .spec-list { margin-top: 0; }
                @media (min-width: 768px) {
                    .tech-data { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
                    .tech-data .spec-list { columns: 1; }
                }
            </style>

            @if($listing->has_vin || filled($listing->vin))
                <div class="vin-banner" style="order:6">
                    <x-icon name="shield" class="h-6 w-6" />
                    <div>
                        <h2>{{ filled($listing->vin) ? __('messages.vin_banner_title') : __('messages.vin_banner_ask_title') }}</h2>
                        <p>{{ filled($listing->vin) ? __('messages.vin_banner_body') : __('messages.vin_banner_ask_body') }}</p>
                    </div>
                </div>
            @endif

            @if($featureCategories->isNotEmpty())
                <div class="card p-4 sm:p-5" style="order:7">
                    <h2 class="section-title">{{ __('messages.features') }}</h2>
                    <div class="mt-4 space-y-5">
                        @foreach($featureCategories as $category)
                            <div>
                                <h3 class="mb-2 text-[0.9375rem] font-bold">{{ $category->name }}</h3>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($category->features as $feature)
                                        <span class="feature-chip">{{ $feature->name }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($descriptionHtml)
                <div
                    class="card p-4 sm:p-5"
                    style="order:8"
                    x-data="{ open: false, long: false, measured: false }"
                    x-init="$nextTick(() => { long = $refs.body.scrollHeight > $refs.body.clientHeight + 2; measured = true })"
                >
                    <h2 class="section-title">{{ __('messages.description') }}</h2>
                    <div
                        x-ref="body"
                        class="listing-description is-clamped rich-text mt-4 max-w-none text-[var(--color-text)]"
                        :class="{ 'is-open': measured && (!long || open) }"
                    >{!! $descriptionHtml !!}</div>
                    <button
                        type="button"
                        class="listing-description-more"
                        x-show="measured && long"
                        x-cloak
                        @click="open = !open"
                        :aria-expanded="open"
                        aria-label="{{ __('messages.read_more') }}"
                        :aria-label="open ? @js(__('messages.show_less')) : @js(__('messages.read_more'))"
                        x-text="open ? @js(__('messages.show_less')) : @js(__('messages.read_more'))"
                    >{{ __('messages.read_more') }}</button>
                </div>
            @endif

        </div>

        <div class="listing-side no-print">
            <x-listing-sidebar
                :listing="$listing"
                :is-favorited="$isFavorited"
                :latest-price-change="$latestPriceChange"
                :market-estimate="$marketEstimate"
                :auction-bids="$auctionBids"
                style="order:4"
            />
        </div>
    </div>

    @if($dealerListings->isNotEmpty())
        <section class="listing-related no-print" style="order:9">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title">{{ __('messages.more_from_dealer') }}</h2>
                @if($listing->company)
                    <a href="{{ route('company.show', $listing->company) }}" class="link-action">{{ __('messages.all_listings') }}<x-icon name="chevron-right" class="h-4 w-4" /></a>
                @endif
            </div>
            <div class="listing-cards-grid">
                @foreach($dealerListings as $item)
                    <x-listing-grid-card :listing="$item" :favorited="in_array($item->id, $favoritedIds)" />
                @endforeach
            </div>
        </section>
    @endif

    @if($similar->isNotEmpty())
        <section class="listing-related no-print" style="order:10">
            <h2 class="section-title mb-4">{{ __('messages.similar') }}</h2>
            <div class="listing-cards-grid">
                @foreach($similar as $item)
                    <x-listing-grid-card :listing="$item" :favorited="in_array($item->id, $favoritedIds)" />
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection