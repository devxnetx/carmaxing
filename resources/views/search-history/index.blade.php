@extends('layouts.app')

@php
    $searchFilterHelper = app(\App\Services\SearchFilterHelper::class);
    // The name follows the visitor's language, and it also fits searches saved before names listed every filter.
    $searchLabels = app(\App\Support\SearchSeoBuilder::class);
@endphp

@section('title', __('messages.search_history'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">{{ __('messages.search_history') }}</h1>
            <p class="page-lead">{{ __('messages.search_history_subtitle') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('saved-searches.index') }}" class="btn-secondary">
                <x-icon name="bell" class="h-4 w-4" /> {{ __('messages.saved_searches') }}
            </a>
            <a href="{{ route('search') }}" class="btn-secondary">{{ __('messages.search') }}</a>
        </div>
    </div>

    @if($searches->isNotEmpty())
        <div class="mt-4 flex justify-end">
            <form method="POST" action="{{ route('search-history.destroy-all') }}" onsubmit="return confirm('{{ __('messages.search_history_clear_confirm') }}')">
                @csrf
                @method('DELETE')
                <button type="submit" class="link-danger">{{ __('messages.search_history_clear_all') }}</button>
            </form>
        </div>
    @endif

    <div class="mt-4 space-y-3">
        @forelse($searches as $search)
            <div class="card p-4">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    <div class="min-w-0 flex-1">
                        <a href="{{ $searchFilterHelper->searchUrlFromFilters($search->filters ?? []) }}" class="font-bold hover:text-brand-600">
                            {{ $searchLabels->labelForFilters($search->filters ?? []) }}
                        </a>
                        <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">
                            {{ __('messages.search_history_searched_at', ['date' => $search->searched_at->timezone('Europe/Sofia')->format('d.m.Y H:i')]) }}
                        </p>
                    </div>
                    <form method="POST" action="{{ route('search-history.destroy', $search) }}" onsubmit="return confirm('{{ __('messages.search_history_delete_confirm') }}')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-danger">{{ __('messages.delete') }}</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="card p-8 text-center text-[var(--color-text-muted)]">
                <p>{{ __('messages.search_history_empty') }}</p>
                <a href="{{ route('search') }}" class="btn-primary mt-4 inline-flex">{{ __('messages.search') }}</a>
            </div>
        @endforelse
    </div>
</div>
@endsection