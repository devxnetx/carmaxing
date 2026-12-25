@extends('layouts.app')

@section('title', __('messages.payment_failed_title'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <div class="card p-4 sm:p-6 text-center sm:p-8">
        <div class="mx-auto flex items-center justify-center h-14 w-14 rounded-full bg-[var(--color-danger-soft)] text-[var(--color-danger)]">
            <x-icon name="x" class="h-7 w-7" />
        </div>
        <h1 class="page-title mt-4">{{ __('messages.payment_failed_title') }}</h1>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $message }}</p>
        <div class="mt-6 space-y-3">
            <a href="{{ route('campaigns.create') }}" class="btn-primary w-full">{{ __('ads.retry') }}</a>
            <a href="{{ route('campaigns.index') }}" class="btn-secondary w-full">{{ __('ads.back') }}</a>
        </div>
    </div>
</div>
@endsection
