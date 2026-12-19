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
        'relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-[var(--color-border)] hover:border-brand-500',
        'text-brand-600' => $active,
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
        class="absolute flex h-4 items-center justify-center rounded-full bg-brand-600 px-1 text-[10px] font-semibold leading-none text-white tabular-nums"
        style="top:-0.35rem;right:-0.35rem;min-width:1rem"
        @if($event === 'compare') x-text="count > 99 ? '99+' : count" @endif
    >{{ (int) $count > 99 ? '99+' : (int) $count }}</span>
</a>
