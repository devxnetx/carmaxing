@props(['listing'])

@php
    $galleryImages = $listing->images->values();
    $firstImage = $galleryImages->first();
    $galleryTitle = $listing->composeDisplayTitle();
    $imageUrls = $galleryImages->map(fn ($img) => [
        'large' => $img->url('large'),
        'medium' => $img->url('medium'),
        'thumb' => $img->url('thumb'),
    ])->values();
    $variants = config('images.listing');
    $photoLabel = __('messages.gallery_photo', ['number' => ':number']);
@endphp

@if($galleryImages->isNotEmpty())
    <div class="listing-print-gallery mb-6 hidden gap-3 print:grid">
        @foreach($galleryImages->take(8) as $image)
            <img
                src="{{ $image->url('large') }}"
                alt="{{ $galleryTitle }}"
                loading="lazy"
                class="h-auto w-full rounded border border-gray-200 object-cover"
                style="max-height: 14rem; break-inside: avoid;"
            >
        @endforeach
    </div>
@endif

<div
    class="listing-gallery card no-print overflow-hidden"
    x-data="listingGallery(@js($imageUrls))"
    @keydown.escape.window="closeLightbox()"
    @keydown.arrow-left.window="lightboxOpen && prev()"
    @keydown.arrow-right.window="lightboxOpen && next()"
>
    <div
        class="relative aspect-[4/3] sm:aspect-[16/10] bg-[var(--color-surface-3)]"
        @touchstart="onTouchStart($event)"
        @touchend="onTouchEnd($event)"
    >
        @if($firstImage)
            <img
                src="{{ $firstImage->url('large') }}"
                srcset="{{ $firstImage->url('thumb') }} {{ (int) $variants['thumb']['max'] }}w, {{ $firstImage->url('medium') }} {{ (int) $variants['medium']['max'] }}w, {{ $firstImage->url('large') }} {{ (int) $variants['large']['max'] }}w"
                :src="images[active].large"
                :srcset="`${images[active].thumb} {{ (int) $variants['thumb']['max'] }}w, ${images[active].medium} {{ (int) $variants['medium']['max'] }}w, ${images[active].large} {{ (int) $variants['large']['max'] }}w`"
                sizes="(max-width: 1024px) 100vw, 66vw"
                alt="{{ $galleryTitle }}"
                width="800"
                height="500"
                fetchpriority="high"
                decoding="async"
                class="h-full w-full cursor-zoom-in object-cover"
                @click="openLightbox()"
            >
        @else
            <div class="flex h-full items-center justify-center text-[var(--color-text-muted)]">{{ __('messages.no_photo') }}</div>
        @endif

        <x-photo-labels :listing="$listing" class="listing-gallery-labels" />
        <button type="button" class="listing-card-action-btn listing-gallery-back lg:hidden" onclick="history.length > 1 ? history.back() : window.location.assign('{{ route('search') }}')" aria-label="{{ __('messages.back_to_results') }}">
            <x-icon name="chevron-left" class="h-5 w-5" />
        </button>

        <template x-if="count > 1">
            <div class="pointer-events-none absolute inset-0 z-10">
                <div class="flex h-full items-center justify-between px-3">
                    <button
                        type="button"
                        @click.stop="prev()"
                        class="listing-card-action-btn pointer-events-auto"
                        aria-label="{{ __('messages.gallery_prev') }}"
                    >
                        <x-icon name="chevron-left" class="h-5 w-5" />
                    </button>
                    <button
                        type="button"
                        @click.stop="next()"
                        class="listing-card-action-btn pointer-events-auto"
                        aria-label="{{ __('messages.gallery_next') }}"
                    >
                        <x-icon name="chevron-right" class="h-5 w-5" />
                    </button>
                </div>
                <span
                    class="photo-label photo-label-count"
                    x-text="`${active + 1} / ${count}`"
                ></span>
            </div>
        </template>
    </div>

    @if($galleryImages->count() > 1)
        <div class="flex gap-1.5 overflow-x-auto border-t border-[var(--color-border)] p-2">
            @foreach($galleryImages as $index => $image)
                <button
                    type="button"
                    @click="select({{ $index }})"
                    @dblclick="openLightbox({{ $index }})"
                    class="relative shrink-0 overflow-hidden rounded-md"
                    :class="active === {{ $index }} ? 'ring-2 ring-brand-600' : 'opacity-80 hover:opacity-100'"
                    aria-label="{{ __('messages.gallery_photo', ['number' => $index + 1]) }}"
                >
                    <img src="{{ $image->url('thumb') }}" alt="" width="96" height="72" loading="lazy" decoding="async" class="h-16 w-24 object-cover sm:h-[4.5rem] sm:w-28">
                </button>
            @endforeach
        </div>
    @endif

    <template x-teleport="body">
        <div
            x-show="lightboxOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-[100] flex flex-col bg-black/95"
            @click.self="closeLightbox()"
        >
            <div class="flex items-center justify-between px-4 py-3 text-white">
                <span class="text-sm" x-text="`${active + 1} / ${count}`"></span>
                <button type="button" @click="closeLightbox()" class="flex h-10 w-10 items-center justify-center rounded-full hover:bg-white/10" aria-label="{{ __('messages.gallery_close') }}">
                    <x-icon name="x" class="h-6 w-6" />
                </button>
            </div>

            <div class="relative flex flex-1 items-center justify-center px-4 pb-4" @touchstart="onTouchStart($event)" @touchend="onTouchEnd($event)">
                <img :src="images[active]?.large" alt="{{ $galleryTitle }}" class="max-h-[75vh] max-w-full object-contain">

                <template x-if="count > 1">
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-between px-4">
                        <button type="button" @click.stop="prev()" class="pointer-events-auto flex h-12 w-12 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="{{ __('messages.gallery_prev') }}">
                            <x-icon name="chevron-left" class="h-5 w-5" />
                        </button>
                        <button type="button" @click.stop="next()" class="pointer-events-auto flex h-12 w-12 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" aria-label="{{ __('messages.gallery_next') }}">
                            <x-icon name="chevron-right" class="h-5 w-5" />
                        </button>
                    </div>
                </template>
            </div>

            <template x-if="count > 1">
                <div class="flex shrink-0 gap-2 overflow-x-auto px-4 pb-4">
                    <template x-for="(url, index) in images" :key="'lb-' + index">
                        <button type="button" @click="select(index)" class="shrink-0 overflow-hidden rounded" :class="active === index ? 'ring-2 ring-white' : 'opacity-50 hover:opacity-90'" :aria-label="@js($photoLabel).replace(':number', index + 1)">
                            <img :src="url.thumb" alt="" class="h-14 w-20 object-cover sm:h-16 sm:w-24">
                        </button>
                    </template>
                </div>
            </template>
        </div>
    </template>
</div>