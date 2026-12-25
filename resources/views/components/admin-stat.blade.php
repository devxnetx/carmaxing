@props(['label', 'value', 'note' => null])

<div class="card p-4">
    <div class="text-xs text-[var(--color-text-muted)]">{{ $label }}</div>
    <div class="mt-1 text-xl font-bold">{{ $value }}</div>
    @if($note)<div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $note }}</div>@endif
</div>
