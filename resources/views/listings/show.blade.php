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
        ['name' => $listing->brand->name, 'url' => route('search', ['brand_id' => $listing->brand_id])],
        ['name' => $listing->breadcrumbModelName(), 'url' => route('search', ['brand_id' => $listing->brand_id, 'model_id' => $listing->model_id])],
        ['name' => $listing->breadcrumbAdName(), 'url' => route('listings.show', $listing)],
    ]" />
    <x-seo.listing-jsonld :listing="$listing" />
@endpush

@section('content')
<div class="listing-page mx-auto max-w-7xl px-4 py-6">
    <x-listing-print-header
        :listing="$listing"
        :latest-price-change="$latestPriceChange"
        :market-estimate="$marketEstimate"
    />

    <x-breadcrumbs class="listing-desktop-only no-print mb-4" :items="[
        ['name' => __('messages.home'), 'url' => route('home')],
        ['name' => $listing->brand->name, 'url' => route('search', ['brand_id' => $listing->brand_id])],
        ['name' => $listing->breadcrumbModelName(), 'url' => route('search', ['brand_id' => $listing->brand_id, 'model_id' => $listing->model_id])],
        ['name' => $listing->breadcrumbAdName()],
    ]" />

    @if($listing->status->isInactive())
        <div class="no-print mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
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
            border-color: #16a34a;
            color: #16a34a;
        }
        .dark .auction-accept {
            border-color: #4ade80;
            color: #4ade80;
        }
        @media (max-width: 1023px) {
            .listing-page { padding-top: 0; }
            .listing-seller-bar {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                z-index: 35;
                margin: 0;
                padding-top: env(safe-area-inset-top, 0px);
                background: var(--color-surface);
            }
            .listing-stack { padding-top: calc(57px + env(safe-area-inset-top, 0px)); }
            .listing-gallery-slot { margin-top: 12px; }
        }
        @media (min-width: 1024px) {
            .listing-stack {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 2rem;
                align-items: start;
            }
            .listing-stack > .listing-main,
            .listing-stack > .listing-side { display: block; min-width: 0; }
            .listing-main { grid-column: span 2; }
            .listing-main > * + * { margin-top: 1.5rem; }
            .listing-side { grid-column: 3; grid-row: 1; position: sticky; top: 5rem; align-self: start; }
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
            color: var(--color-brand-600);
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
            @if($listing->has_vin || $videoEmbed || $listing->vr_url)
                <div class="space-y-3" style="order:3">
                    @if($listing->has_vin || $listing->vr_url)
                        <div class="flex flex-wrap items-center gap-2">
                            @if($listing->has_vin)
                                <span class="badge bg-[var(--color-surface-3)]">VIN</span>
                            @endif
                            @if($listing->vr_url)
                                <a href="{{ $listing->vr_url }}" class="badge bg-[var(--color-surface-3)]" target="_blank" rel="noopener">360°</a>
                            @endif
                        </div>
                    @endif
                    @if($videoEmbed)
                        <div class="aspect-video overflow-hidden rounded-xl bg-black">
                            <iframe src="{{ $videoEmbed }}" class="h-full w-full" title="{{ __('messages.has_video') }}" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
                        </div>
                    @endif
                </div>
            @endif

            @php
                $highlightSpecs = array_values(array_filter([
                    ['label' => __('messages.year'), 'value' => $listing->year],
                    ['label' => __('messages.location'), 'value' => $listing->locationLabel()],
                    ['label' => __('messages.mileage'), 'value' => $listing->mileage ? number_format($listing->mileage).' '.__('messages.km') : null],
                    ['label' => __('messages.fuel_type'), 'value' => ListingPresenter::fuelLabel($listing->fuel_type)],
                    ['label' => __('messages.power'), 'value' => $listing->engine_power_hp ? $listing->engine_power_hp.' '.__('messages.hp') : null],
                    ['label' => __('messages.displacement'), 'value' => $listing->engine_displacement_cc ? $listing->engine_displacement_cc.' '.__('messages.cc') : null],
                    ['label' => __('messages.transmission'), 'value' => ListingPresenter::transmissionLabel($listing->transmission)],
                    ['label' => __('messages.euro_standard'), 'value' => ListingPresenter::euroLabel($listing->euro_standard)],
                    ['label' => __('messages.color'), 'value' => $listing->color_exterior],
                ], fn ($spec) => filled($spec['value'])));
            @endphp

            @if($highlightSpecs !== [])
                <div class="card overflow-hidden" style="order:5">
                    <div class="grid grid-cols-2 gap-px bg-[var(--color-border)] sm:grid-cols-4">
                        @foreach(array_slice($highlightSpecs, 0, 8) as $spec)
                            <div class="flex flex-col bg-[var(--color-surface)] px-4 py-3 text-sm">
                                <span class="text-xs text-[var(--color-text-muted)]">{{ $spec['label'] }}</span>
                                <span class="mt-0.5 font-semibold">{{ $spec['value'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card p-6" style="order:6">
                <h2 class="text-lg font-semibold">{{ __('messages.technical_data') }}</h2>
                <div class="mt-4 grid gap-6 md:grid-cols-2">
                    <div>
                        <h3 class="mb-3 text-sm font-medium text-[var(--color-text-muted)]">{{ __('messages.basic_data') }}</h3>
                        <dl class="divide-y divide-[var(--color-border)] text-sm">
                            @foreach([
                                __('messages.brand') => $listing->brand->name,
                                __('messages.model') => $listing->model->name,
                                __('messages.year') => $listing->year,
                                __('messages.location') => $listing->locationLabel(),
                                __('messages.mileage') => $listing->mileage ? number_format($listing->mileage).' '.__('messages.km') : null,
                                __('messages.fuel_type') => ListingPresenter::fuelLabel($listing->fuel_type),
                                __('messages.power') => $listing->engine_power_hp ? $listing->engine_power_hp.' '.__('messages.hp') : null,
                                __('messages.displacement') => $listing->engine_displacement_cc ? $listing->engine_displacement_cc.' '.__('messages.cc') : null,
                                __('messages.transmission') => ListingPresenter::transmissionLabel($listing->transmission),
                                __('messages.drivetrain') => ListingPresenter::drivetrainLabel($listing->drivetrain),
                                __('messages.body_type') => ListingPresenter::bodyLabel($listing->body_type),
                            ] as $label => $value)
                                @if($value)
                                    <div class="flex justify-between gap-4 py-2.5">
                                        <dt class="text-[var(--color-text-muted)]">{{ $label }}</dt>
                                        <dd class="text-right font-medium">{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                    <div>
                        <h3 class="mb-3 text-sm font-medium text-[var(--color-text-muted)]">{{ __('messages.specifications') }}</h3>
                        <dl class="divide-y divide-[var(--color-border)] text-sm">
                            @foreach([
                                __('messages.color') => $listing->color_exterior,
                                __('messages.interior') => $listing->color_interior,
                                __('messages.doors') => $listing->doors,
                                __('messages.seats') => $listing->seats,
                                __('messages.euro_standard') => ListingPresenter::euroLabel($listing->euro_standard),
                                __('messages.registration_type') => ListingPresenter::registrationLabel($listing->registration_type),
                                __('messages.condition') => $listing->condition === 'new' ? __('messages.condition_new') : ($listing->condition === 'used' ? __('messages.condition_used') : null),
                                __('messages.vin') => $listing->vin,
                                __('messages.wltp_consumption') => $listing->wltp_consumption ? $listing->wltp_consumption.' l/100km' : null,
                                __('messages.battery_capacity') => $listing->battery_capacity_kwh ? $listing->battery_capacity_kwh.' kWh' : null,
                                __('messages.warranty') => $listing->warranty_until?->format('d.m.Y'),
                                __('messages.first_registration') => $listing->first_registration_date?->format('d.m.Y'),
                            ] as $label => $value)
                                @if($value)
                                    <div class="flex justify-between gap-4 py-2.5">
                                        <dt class="text-[var(--color-text-muted)]">{{ $label }}</dt>
                                        <dd class="text-right font-medium">{{ $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                </div>
            </div>

            @if($featureCategories->isNotEmpty())
                <div class="card p-6" style="order:7">
                    <h2 class="text-lg font-semibold">{{ __('messages.features') }}</h2>
                    <div class="mt-4 space-y-5">
                        @foreach($featureCategories as $category)
                            <div>
                                <h3 class="mb-2 text-sm font-medium">{{ $category->name }}</h3>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($category->features as $feature)
                                        <span class="badge bg-[var(--color-surface-3)] text-[var(--color-text)]">{{ $feature->name }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($descriptionHtml)
                <div
                    class="card p-6"
                    style="order:8"
                    x-data="{ open: false, long: false, measured: false }"
                    x-init="$nextTick(() => { long = $refs.body.scrollHeight > $refs.body.clientHeight + 2; measured = true })"
                >
                    <h2 class="text-lg font-semibold">{{ __('messages.description') }}</h2>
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
                        x-text="open ? @js(__('messages.show_less')) : @js(__('messages.read_more'))"
                    ></button>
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
                <h2 class="text-lg font-semibold">{{ __('messages.more_from_dealer') }}</h2>
                @if($listing->company)
                    <a href="{{ route('company.show', $listing->company) }}" class="text-sm text-brand-600 hover:underline">{{ __('messages.all_listings') }} →</a>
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
            <h2 class="mb-4 text-lg font-semibold">{{ __('messages.similar') }}</h2>
            <div class="listing-cards-grid">
                @foreach($similar as $item)
                    <x-listing-grid-card :listing="$item" :favorited="in_array($item->id, $favoritedIds)" />
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection