{{-- The parts of a car for parts. A buyer asks about one, the seller marks what is sold. --}}
@props(['listing'])

@php
    use App\Support\ActingProfile;
    use App\Support\CarParts;

    $viewer = auth()->user();
    $manages = ActingProfile::managesListing($viewer, $listing);
    $canAsk = ! $manages && $listing->acceptsContact() && ! ActingProfile::belongsToSeller($viewer, $listing);
    $wanted = request()->query('part');
    $parts = $listing->sortedParts(is_string($wanted) ? $wanted : null);
    $left = $parts->reject->isSold()->count();
    $shown = 10;
@endphp

<section
    id="parts"
    {{ $attributes->class('card p-4 sm:p-5') }}
    x-data="{ query: '', open: {{ $manages ? 'true' : 'false' }}, names: @js($parts->map(fn ($part) => mb_strtolower($part->name()))->all()), shows(index) { const query = this.query.trim().toLowerCase(); return query ? this.names[index].includes(query) : this.open || index < {{ $shown }}; } }"
>
    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
        <h2 class="section-title">{{ __('messages.form_step_parts') }}</h2>
        <span class="text-sm text-[var(--color-text-muted)]">{{ trans_choice('messages.parts_count', $left, ['count' => $left]) }}</span>
    </div>
    <input type="search" x-model="query" class="input no-print mt-3" placeholder="{{ __('messages.part_find') }}" aria-label="{{ __('messages.part_find') }}">
    <ul class="part-list mt-2">
        @foreach($parts as $part)
            <li @class(['part-row', 'is-sold' => $part->isSold()]) x-show="shows({{ $loop->index }})" @if($loop->index >= $shown && ! $manages) x-cloak @endif>
                <x-part-icon :name="CarParts::icon($part->part)" class="h-6 w-6 shrink-0" />
                <div class="min-w-0 flex-1">
                    <div class="part-row-name">{{ $part->name() }}</div>
                    <div class="part-row-price">{{ $part->isSold() ? __('messages.part_sold') : $part->priceLabel() }}</div>
                </div>
                @if($manages)
                    <form method="POST" action="{{ route('listings.parts.update', [$listing, $part->part]) }}" class="no-print">
                        @csrf
                        <input type="hidden" name="sold" value="{{ $part->isSold() ? 0 : 1 }}">
                        <button type="submit" class="btn-secondary part-row-button">{{ $part->isSold() ? __('messages.part_mark_available') : __('messages.part_mark_sold') }}</button>
                    </form>
                @elseif($canAsk && ! $part->isSold())
                    @if($viewer)
                        <form method="POST" action="{{ route('listings.messages.start', $listing) }}" class="no-print">
                            @csrf
                            <input type="hidden" name="part" value="{{ $part->part }}">
                            <button type="submit" class="part-row-button is-ask" aria-label="{{ __('messages.part_ask') }}: {{ $part->name() }}">{{ __('messages.part_ask') }}</button>
                        </form>
                    @else
                        <a href="{{ route('login', ['redirect' => route('listings.show', [$listing, 'part' => $part->part])]) }}" class="part-row-button is-ask no-print" aria-label="{{ __('messages.part_ask') }}: {{ $part->name() }}">{{ __('messages.part_ask') }}</a>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>
    <p class="mt-3 text-sm text-[var(--color-text-muted)]" x-show="query.trim() && !names.some((name) => name.includes(query.trim().toLowerCase()))" x-cloak>{{ __('messages.part_not_found') }}</p>
    @if($parts->count() > $shown && ! $manages)
        <button type="button" class="btn-secondary no-print mt-4 w-full" x-show="!open && !query.trim()" @click="open = true">{{ __('messages.parts_show_all') }}</button>
    @endif
</section>
