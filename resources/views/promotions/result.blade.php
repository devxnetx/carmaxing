@extends('layouts.app')

@section('title', __('messages.payment_failed_title'))

@section('content')
@php
    $canRetry = $listing && $listing->status->isPublic() && ! $listing->activePromotion()->exists();
@endphp
<div class="mx-auto max-w-lg px-4 py-8">
    <div class="card p-6 text-center sm:p-8">
        <div class="mx-auto flex items-center justify-center text-red-800" style="width:3.5rem;height:3.5rem;border-radius:9999px;background:#fee2e2">
            <x-icon name="x" class="h-7 w-7" />
        </div>
        <h1 class="mt-4 text-2xl font-bold">{{ __('messages.payment_failed_title') }}</h1>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $message }}</p>
        @if($listing)
            <p class="mt-4 font-semibold">{{ $listing->title }}</p>
        @endif
        <div class="mt-6 space-y-3">
            @if($canRetry)
                <a href="{{ route('dashboard', ['boost' => $listing->id]) }}" class="btn-primary w-full">{{ __('messages.payment_retry') }}</a>
            @endif
            <a href="{{ route('dashboard') }}" class="btn-secondary w-full">{{ __('messages.payment_back') }}</a>
        </div>
    </div>
</div>
@endsection
