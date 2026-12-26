@extends('layouts.app')

@section('title', __('messages.subscriptions'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <div>
        <h1 class="page-title">{{ __('messages.subscriptions') }}</h1>
        <p class="page-lead">{{ __('messages.subscriptions_subtitle') }}</p>
    </div>

    <div
        class="mt-6 space-y-4"
        x-data="subscriptionToggles(@js(collect($rows)->mapWithKeys(fn ($row) => [$row['key'] => (bool) $user->{$row['key']}])), '{{ route('subscriptions.update') }}')"
    >
        @foreach($rows as $row)
            <div class="card p-5">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <x-icon :name="$row['icon']" class="h-5 w-5 text-brand-600" />
                            <h2 class="font-semibold">{{ $row['title'] }}</h2>
                        </div>
                        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $row['text'] }}</p>
                    </div>
                    <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                        <input type="checkbox" class="peer sr-only" aria-label="{{ $row['title'] }}" :checked="settings.{{ $row['key'] }}" @change="toggle('{{ $row['key'] }}', $event.target.checked)" :disabled="saving">
                        <span class="h-6 w-11 rounded-full bg-[var(--color-control-border)] after:absolute after:left-[2px] after:top-[2px] after:h-5 after:w-5 after:rounded-full after:bg-white after:transition peer-checked:bg-brand-600 peer-checked:after:translate-x-5 peer-disabled:opacity-50"></span>
                    </label>
                </div>
            </div>
        @endforeach
    </div>

    <p class="mt-4 text-sm text-[var(--color-text-muted)]">
        {{ __('messages.subscriptions_searches') }}
        <a href="{{ route('saved-searches.index') }}" class="text-brand-600 hover:underline">{{ __('messages.saved_searches') }}</a>
    </p>
    <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('emails.stop_page.important') }}</p>
</div>
@endsection
