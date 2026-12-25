@props([
    'href',
    'icon',
    'label',
    'count' => 0,
    'event' => null,
    'active' => false,
])

<a
    href="{{ $href }}"
    @class([
        'relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full hover:bg-[var(--color-surface-3)]',
        'bg-[var(--color-accent-soft)] text-brand-600' => $active,
        'text-[var(--color-text)]' => ! $active,
    ])
    aria-label="{{ $label }}"
    @if($event === 'compare')
        x-data="{ count: {{ (int) $count }} }"
        @compare-updated.window="count = Number($event.detail?.count ?? count)"
    @endif
>
    <x-icon :name="$icon" class="h-5 w-5" />
    <span
        class="absolute flex h-4 items-center justify-center rounded-full bg-brand-600 px-1 text-xs font-semibold leading-none text-white tabular-nums"
        style="top:-0.125rem;right:-0.125rem;min-width:1rem"
        @if($event === 'compare') x-text="count > 99 ? '99+' : count" @endif
    >{{ (int) $count > 99 ? '99+' : (int) $count }}</span>
</a>
