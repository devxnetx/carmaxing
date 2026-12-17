@props(['size' => 'md', 'showText' => true, 'showIcon' => true])

@php
    $sizes = [
        'sm' => ['box' => 'h-8 w-8', 'title' => 'text-lg'],
        'md' => ['box' => 'h-10 w-10', 'title' => 'text-xl'],
        'lg' => ['box' => 'h-12 w-12', 'title' => 'text-2xl'],
    ];
    $s = $sizes[$size] ?? $sizes['md'];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
    @if($showIcon)
        <img src="{{ asset('favicon.svg') }}" alt="" class="{{ $s['box'] }} shrink-0" width="32" height="32">
    @endif
    @if($showText)
        <span class="{{ $s['title'] }} font-semibold tracking-tight">{{ config('app.name', 'CARMAXING') }}</span>
    @endif
</span>
