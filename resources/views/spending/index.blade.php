@extends('layouts.app')

@section('title', __('messages.spending_history'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-6 sm:py-8">
    <h1 class="text-2xl font-bold">{{ __('messages.spending_history') }}</h1>

    @if($rows->isEmpty())
        <div class="card mt-6 p-8 text-center text-[var(--color-text-muted)]">{{ __('messages.spending_empty') }}</div>
    @else
        <div class="mt-6 space-y-3">
            @foreach($rows as $row)
                <article class="card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="font-semibold">{{ $row['description'] }}</h2>
                            @if($row['listing_title'])
                                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $row['listing_title'] }}</p>
                            @endif
                            @if($row['detail'])
                                <p class="mt-1 text-sm">{{ $row['detail'] }}</p>
                            @endif
                        </div>
                        <p class="shrink-0 font-semibold text-brand-600">{{ $row['amount_label'] }}</p>
                    </div>
                    <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ $row['spent_at']?->timezone('Europe/Sofia')->format('d.m.Y H:i') }}</p>
                </article>
            @endforeach
        </div>
    @endif
</div>
@endsection
