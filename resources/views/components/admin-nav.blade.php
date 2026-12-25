@php
    use App\Support\AdminNavigation;
    $dashboardActive = request()->routeIs('admin.dashboard');
@endphp

<a
    href="{{ route('admin.dashboard') }}"
    @class([
        'flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition',
        'bg-brand-600 text-white' => $dashboardActive,
        'text-[var(--color-text)] hover:bg-[var(--color-surface-3)]' => ! $dashboardActive,
    ])
>
    <x-icon name="dashboard" class="h-4 w-4 shrink-0" />
    <span>{{ __('admin.nav_dashboard') }}</span>
</a>

<a
    href="{{ route('admin.schedule.index') }}"
    @class([
        'flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition',
        'bg-brand-600 text-white' => request()->routeIs('admin.schedule.*'),
        'text-[var(--color-text)] hover:bg-[var(--color-surface-3)]' => ! request()->routeIs('admin.schedule.*'),
    ])
>
    <x-icon name="clock" class="h-4 w-4 shrink-0" />
    <span>{{ __('admin.nav_schedule') }}</span>
</a>

@foreach(AdminNavigation::areas() as $area)
    <p class="px-3 pb-1 pt-4 text-xs font-semibold text-[var(--color-text-muted)]">{{ $area['label'] }}</p>
    @foreach($area['items'] as $link)
        @php $active = AdminNavigation::isActive($link); @endphp
        @if(! empty($link['group']))
            <p class="px-3 pb-0.5 pt-2 text-xs text-[var(--color-text-muted)]">{{ $link['group'] }}</p>
        @endif
        <a
            href="{{ AdminNavigation::href($link) }}"
            @if(! empty($link['external'])) target="_blank" rel="noopener noreferrer" @endif
            @class([
                'flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition',
                'bg-brand-600 text-white' => $active,
                'text-[var(--color-text)] hover:bg-[var(--color-surface-3)]' => ! $active,
            ])
        >
            <x-icon :name="$link['icon']" class="h-4 w-4 shrink-0" />
            <span>{{ $link['label'] }}</span>
            @if(! empty($link['badge']))
                <span class="ml-auto rounded-full bg-red-600 px-2 text-xs font-bold text-white">{{ $link['badge'] }}</span>
            @endif
        </a>
    @endforeach
@endforeach
