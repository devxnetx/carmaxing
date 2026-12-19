@extends('layouts.app')

@section('title', __('messages.payment_failed_title'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-8">
    <div class="card p-6 text-center sm:p-8">
        <div class="mx-auto flex items-center justify-center text-red-800" style="width:3.5rem;height:3.5rem;border-radius:9999px;background:#fee2e2">
            <x-icon name="x" class="h-7 w-7" />
        </div>
        <h1 class="mt-4 text-2xl font-bold">{{ __('messages.payment_failed_title') }}</h1>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $message }}</p>
        <div class="mt-6 space-y-3">
            <a href="{{ route('campaigns.create') }}" class="btn-primary w-full">{{ __('ads.retry') }}</a>
            <a href="{{ route('campaigns.index') }}" class="btn-secondary w-full">{{ __('ads.back') }}</a>
        </div>
    </div>
</div>
@endsection
