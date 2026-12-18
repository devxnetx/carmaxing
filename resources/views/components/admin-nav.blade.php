@props(['mobile' => false])

@php
    use App\Support\AdminNavigation;
    $links = AdminNavigation::items();
    $inArea = AdminNavigation::current() !== null;
@endphp

@if($inArea)
    <a
        href="{{ route('admin.home') }}"
        @class([
            'flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-[var(--color-text-muted)] transition hover:bg-[var(--color-surface-3)] hover:text-[var(--color-text)]',
            'mb-2' => ! $mobile,
            'rounded-full border border-[var(--color-border)] px-3 py-1.5' => $mobile,
        ])
    >
        <x-icon name="grid" class="h-4 w-4 shrink-0" />
        <span>{{ __('admin.all_areas') }}</span>
    </a>
@endif

@foreach($links as $link)
    @php $active = AdminNavigation::isActive($link); @endphp
    <a
        href="{{ AdminNavigation::href($link) }}"
        @if(! empty($link['external'])) target="_blank" rel="noopener noreferrer" @endif
        @class([
            'flex items-center gap-2 rounded-lg px-3 py-2 text-sm transition',
            'bg-brand-600 text-white' => $active && ! $mobile,
            'bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300' => $active && $mobile,
            'text-[var(--color-text)] hover:bg-[var(--color-surface-3)]' => ! $active && ! $mobile,
            'rounded-full border border-[var(--color-border)] px-3 py-1.5' => $mobile && ! $active,
        ])
    >
        <x-icon :name="$link['icon']" class="h-4 w-4 shrink-0" />
        <span>{{ $link['label'] }}</span>
    </a>
@endforeach