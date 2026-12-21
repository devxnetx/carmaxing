@extends('layouts.app')

@section('title', __('messages.payment_failed_title'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-8">
    <div class="card p-6 text-center sm:p-8">
        <h1 class="text-2xl font-bold">{{ __('messages.payment_failed_title') }}</h1>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $message }}</p>
        <div class="mt-6 space-y-3">
            <a href="{{ route('wallet.show') }}" class="btn-primary w-full">{{ __('messages.payment_retry') }}</a>
            <a href="{{ route('dashboard') }}" class="btn-secondary w-full">{{ __('messages.payment_back') }}</a>
        </div>
    </div>
</div>
@endsection
