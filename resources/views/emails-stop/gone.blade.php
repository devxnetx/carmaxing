@extends('layouts.app')

@section('title', __('emails.stop_page.title'))

@push('meta')
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="mx-auto max-w-lg px-4 py-10 lg:py-16">
    <div class="card p-6 sm:p-8">
        <h1 class="page-title">{{ __('emails.stop_page.gone') }}</h1>
        <p class="mt-3 text-[var(--color-text-muted)]">{{ __('emails.stop_page.gone_text') }}</p>
    </div>
</div>
@endsection
