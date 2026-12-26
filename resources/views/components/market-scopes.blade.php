@props(['active' => null, 'pills' => false])

@php
    $counts = app(\App\Services\CatalogCountService::class);
    $scopes = [
        'bg' => ['label' => __('messages.search_in_bg'), 'href' => route('search', ['location_type' => 'bg']), 'icon' => 'map-pin', 'count' => $counts->publishedBulgariaCount()],
        'auction' => ['label' => __('messages.search_auctions_short'), 'href' => route('search', ['pricing_type' => 'auction']), 'icon' => 'clock', 'count' => $counts->publishedAuctionCount()],
        'parts' => ['label' => __('messages.search_scope_parts'), 'href' => route('search.parts'), 'icon' => 'cog', 'count' => $counts->publishedPartsCount()],
        'abroad' => ['label' => __('messages.location_abroad'), 'href' => route('search', ['location_type' => 'abroad']), 'icon' => 'globe', 'count' => $counts->publishedAbroadCount()],
        'dealers' => ['label' => __('messages.dealers_nav'), 'href' => route('dealers.index'), 'icon' => 'building', 'count' => \App\Models\Company::query()->count()],
    ];
@endphp

<nav {{ $attributes->class([$pills ? 'market-pills' : 'market-tabs']) }} aria-label="{{ __('messages.search_scope_label') }}">
    @foreach($scopes as $key => $item)
        <a
            href="{{ $item['href'] }}"
            @class([$pills ? 'market-pill' : 'market-tab', 'is-on' => $active === $key])
            @if($active === $key) aria-current="page" @endif
        >
            <x-icon :name="$item['icon']" class="h-4 w-4 shrink-0" />
            <span>{{ $item['label'] }}</span>
            <span class="market-count">{{ number_format($item['count']) }}</span>
        </a>
    @endforeach
</nav>
