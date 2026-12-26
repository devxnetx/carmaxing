@extends('layouts.app')

@section('title', __('ads.edit_creative'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <a href="{{ route('campaigns.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('ads.nav') }}</a>
    <h1 class="page-title mt-4">{{ __('ads.edit_creative') }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.edit_creative_hint') }}</p>

    @if($errors->any())
        <div class="notice-danger mt-4">
            <p class="font-medium">{{ __('messages.form_validation_summary') }}</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('campaigns.update', $campaign) }}" enctype="multipart/form-data" class="mt-6 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <label class="label">{{ __('ads.link') }}</label>
            <input name="link" type="url" value="{{ old('link', $campaign->shownLink()) }}" class="input" required maxlength="500">
        </div>
        <div>
            <label class="label">{{ __('ads.desktop_image') }}</label>
            <input name="desktop_image" type="file" accept="image/jpeg,image/png,image/webp" class="input">
            <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ $campaign->shownSpot()->desktopSizeLabel() }}</p>
        </div>
        @if($campaign->shownSpot()->hasMobile())
            <div>
                <label class="label">{{ __('ads.mobile_image') }}</label>
                <input name="mobile_image" type="file" accept="image/jpeg,image/png,image/webp" class="input">
                <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ $campaign->shownSpot()->mobileSizeLabel() }}</p>
            </div>
        @endif
        <button type="submit" class="btn-primary">{{ __('messages.save') }}</button>
    </form>
</div>
@endsection
