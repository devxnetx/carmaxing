@extends('layouts.app')

@php
    $searchFilterHelper = app(\App\Services\SearchFilterHelper::class);
@endphp

@section('title', __('messages.saved_searches'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">{{ __('messages.saved_searches') }}</h1>
            <p class="page-lead">{{ __('messages.saved_searches_subtitle') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('search-history.index') }}" class="btn-secondary">
                <x-icon name="clock" class="h-4 w-4" /> {{ __('messages.search_history') }}
            </a>
            <a href="{{ route('search') }}" class="btn-secondary">{{ __('messages.search') }}</a>
        </div>
    </div>

    <div class="mt-6 space-y-3">
        @forelse($searches as $search)
            <div class="card p-4">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <div class="min-w-0 basis-full sm:flex-1 sm:basis-0">
                        <a href="{{ $searchFilterHelper->searchUrlFromFilters($search->filters ?? []) }}" class="font-bold hover:text-brand-600">
                            {{ $search->name }}
                        </a>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">
                            {{ trans_choice('messages.saved_search_matches', $search->last_match_count) }}
                            @if($search->last_notified_at)
                                · {{ __('messages.saved_search_last_alert', ['date' => $search->last_notified_at->timezone('Europe/Sofia')->format('d.m.Y H:i')]) }}
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4">
                        <form method="POST" action="{{ route('saved-searches.toggle-alert', $search) }}">
                            @csrf
                            <button type="submit" class="{{ $search->alert_enabled ? 'pill-good' : 'pill-muted' }}">
                                {{ $search->alert_enabled ? __('messages.alerts_on') : __('messages.alerts_off') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('saved-searches.destroy', $search) }}" onsubmit="return confirm('{{ __('messages.saved_search_delete_confirm') }}')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-danger">{{ __('messages.delete') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-[var(--color-text-muted)]">
                <p>{{ __('messages.saved_searches_empty') }}</p>
                <a href="{{ route('search') }}" class="btn-primary mt-4 inline-flex">{{ __('messages.search') }}</a>
            </div>
        @endforelse
    </div>
</div>
@endsection