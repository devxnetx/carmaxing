@extends('layouts.admin')

@section('title', __('admin.choose_area'))

@section('content')
<div class="w-full">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.choose_area') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.choose_area_hint') }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        @foreach(\App\Support\AdminNavigation::areas() as $area)
            <a href="{{ $area['url'] }}" class="card flex items-start gap-4 border border-[var(--color-border)] p-5 transition hover:border-brand-500">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                    <x-icon :name="$area['icon']" class="h-5 w-5" />
                </span>
                <span class="min-w-0">
                    <span class="block text-lg font-semibold">{{ $area['label'] }}</span>
                    <span class="mt-1 block text-sm text-[var(--color-text-muted)]">{{ $area['description'] }}</span>
                </span>
            </a>
        @endforeach
    </div>
</div>
@endsection
