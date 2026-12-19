@props([
    'icon',
    'href' => null,
    'tone' => 'secondary',
])

@php
    $class = $tone === 'primary' ? 'btn-primary px-3 py-1.5 text-xs' : 'btn-secondary px-3 py-1.5 text-xs';
    if ($tone === 'danger') {
        $class .= ' text-red-600';
    }
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $class]) }}>
        <x-icon :name="$icon" class="h-4 w-4" />
        {{ $slot }}
    </a>
@else
    <button type="submit" {{ $attributes->merge(['class' => $class]) }}>
        <x-icon :name="$icon" class="h-4 w-4" />
        {{ $slot }}
    </button>
@endif
