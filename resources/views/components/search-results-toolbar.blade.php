@props([
    'total',
    'scope',
    'correctSearchUrl' => null,
    'showSaveSearch' => true,
    'showViewModes' => true,
    'showSort' => true,
    'sortOptions' => null,
    'viewMode' => 'grid',
])

@php
    use App\Enums\SearchScope;

    $sortOptions ??= match ($scope) {
        SearchScope::Auctions => [
            'ending_soon' => __('messages.sort_ending_soon'),
            'price_asc' => __('messages.sort_price_asc'),
            'price_desc' => __('messages.sort_price_desc'),
            'year_desc' => __('messages.sort_year_desc'),
            'newest' => __('messages.sort_newest'),
        ],
        SearchScope::Imports => [
            'ending_soon' => __('messages.sort_ending_soon'),
            'newest' => __('messages.sort_newest'),
            'price_asc' => __('messages.sort_price_asc'),
            'price_desc' => __('messages.sort_price_desc'),
            'year_desc' => __('messages.sort_year_desc'),
            'mileage_asc' => __('messages.sort_mileage_asc'),
        ],
        default => [
            'newest' => __('messages.sort_newest'),
            'price_asc' => __('messages.sort_price_asc'),
            'price_desc' => __('messages.sort_price_desc'),
            'year_desc' => __('messages.sort_year_desc'),
            'mileage_asc' => __('messages.sort_mileage_asc'),
        ],
    };
@endphp

<div class="results-toolbar">
    <p class="results-toolbar-count">
        @if($slot->isNotEmpty())
            {{ $slot }}
        @else
            <strong>{{ number_format($total) }}</strong> {{ __('messages.results') }}
        @endif
    </p>
    <div class="results-toolbar-actions">
        @if($correctSearchUrl)
            <a href="{{ $correctSearchUrl }}" class="btn-secondary">
                <x-icon name="sliders" class="h-4 w-4" />
                <span class="sm:hidden">{{ __('messages.filters') }}</span>
                <span class="hidden sm:inline">{{ __('messages.correct_this_search') }}</span>
            </a>
        @endif

        @if($showSaveSearch && in_array($scope, [SearchScope::Listings, SearchScope::Imports, SearchScope::Parts], true))
            @auth
                <form method="POST" action="{{ route('saved-searches.store') }}">
                    @csrf
                    <input type="hidden" name="scope" value="{{ $scope->value }}">
                    @foreach(request()->except('page') as $key => $value)
                        @if(is_array($value))
                            @foreach(array_filter($value, 'is_scalar') as $v)
                                <input type="hidden" name="{{ $key }}[]" value="{{ $v }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <button type="submit" class="btn-secondary w-full">
                        <x-icon name="bell" class="h-4 w-4" /> {{ __('messages.save_search') }}
                    </button>
                </form>
            @endauth
        @endif

        @if($showViewModes)
            <div class="segmented results-toolbar-views">
                <a href="{{ request()->fullUrlWithQuery(['view' => 'grid', 'page' => null]) }}" @class(['is-on' => $viewMode === 'grid'])>
                    <x-icon name="grid" class="h-4 w-4" /> {{ __('messages.view_grid') }}
                </a>
                <a href="{{ request()->fullUrlWithQuery(['view' => 'list', 'page' => null]) }}" @class(['is-on' => $viewMode === 'list'])>
                    <x-icon name="list" class="h-4 w-4" /> {{ __('messages.view_list') }}
                </a>
            </div>
        @endif

        @if($showSort)
            <form method="GET" class="results-toolbar-sort">
                @foreach(request()->except('sort', 'page') as $key => $value)
                    @if(is_array($value))
                        @foreach(array_filter($value, 'is_scalar') as $v)
                            <input type="hidden" name="{{ $key }}[]" value="{{ $v }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <select name="sort" class="input" onchange="this.form.submit()" aria-label="{{ __('messages.sort_by') }}">
                    @foreach($sortOptions as $value => $label)
                        <option value="{{ $value }}" @selected(request('sort', array_key_first($sortOptions)) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>
</div>
