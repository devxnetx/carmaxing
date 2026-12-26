@extends('layouts.app')

@section('title', __('emails.stop_page.title'))

@push('meta')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
<div class="mx-auto max-w-lg px-4 py-10 lg:py-16">
    <div class="card p-6 sm:p-8">
        <h1 class="page-title">{{ $stopped ? __('emails.stop_page.done') : __('emails.stop_page.ask') }}</h1>

        @if($address)
            <p class="mt-3 text-[var(--color-text-muted)]">{{ $stopped ? __('emails.stop_page.done_text', ['address' => $address]) : __('emails.stop_page.ask_text', ['address' => $address]) }}</p>
        @endif
        <p class="mt-2 font-semibold">{{ $name }}</p>

        @if($sample)
            <p class="notice-warn mt-5">{{ __('emails.stop_page.sample') }}</p>
        @else
            <form method="POST" action="{{ $action }}" class="mt-6">
                @csrf
                <input type="hidden" name="enabled" value="{{ $stopped ? 1 : 0 }}">
                <button type="submit" class="{{ $stopped ? 'btn-secondary' : 'btn-primary' }} w-full">{{ $stopped ? __('emails.stop_page.undo') : __('emails.stop_page.button') }}</button>
            </form>
        @endif

        @if($stopped && $otherSearches > 0)
            <form method="POST" action="{{ $action }}" class="mt-3">
                @csrf
                <input type="hidden" name="enabled" value="0">
                <input type="hidden" name="all" value="1">
                <button type="submit" class="btn-secondary w-full">{{ trans_choice('emails.stop_page.all_searches', $otherSearches) }}</button>
            </form>
        @endif

        @if($hasAccount)
            <p class="mt-6 text-sm text-[var(--color-text-muted)]">{{ __('emails.stop_page.important') }}</p>
            <p class="mt-2 text-sm"><a href="{{ route('subscriptions.index') }}" class="text-brand-600 hover:underline">{{ __('emails.stop_page.settings') }}</a></p>
        @endif
    </div>
</div>
@endsection
