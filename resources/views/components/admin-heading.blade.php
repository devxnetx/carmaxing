@props(['title', 'hint' => null])

<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div class="min-w-0">
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @if($hint)<p class="mt-1 max-w-2xl text-sm text-[var(--color-text-muted)]">{{ $hint }}</p>@endif
    </div>
    {{ $slot }}
</div>
