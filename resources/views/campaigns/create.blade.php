@extends('layouts.app')

@section('title', __('ads.create'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <a href="{{ route('campaigns.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('ads.nav') }}</a>
    <h1 class="page-title mt-4">{{ __('ads.create') }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.company_hint') }}</p>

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

    <form
        method="POST"
        action="{{ route('campaigns.store') }}"
        enctype="multipart/form-data"
        class="mt-6 space-y-4"
        x-data="{
            spot: @js(old('spot', '')),
            phoneSpots: @js(collect($spots)->filter(fn ($spot) => $spot->hasMobile())->map(fn ($spot) => $spot->value)->values()),
        }"
    >
        @csrf
        <div>
            <label class="label">{{ __('ads.heading') }}</label>
            <input name="name" value="{{ old('name') }}" class="input" required maxlength="80">
        </div>
        <div>
            <label class="label">{{ __('ads.spot') }}</label>
            <select name="spot" class="input" x-model="spot" required>
                <option value="">—</option>
                @foreach($spots as $spot)
                    <option value="{{ $spot->value }}" @selected(old('spot') === $spot->value)>{{ $spot->label() }} ({{ $spot->optionSizeLabel() }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label">{{ __('ads.choose_pack') }}</label>
            <div class="space-y-2">
                @foreach($quotes as $quote)
                    <label class="flex items-center justify-between gap-3 min-h-11 rounded-[0.625rem] border border-[var(--color-field-border)] bg-[var(--color-surface)] px-3 py-2 text-[0.9375rem]">
                        <span class="flex flex-wrap items-center gap-x-2">
                            <input type="radio" class="h-4 w-4" name="impressions" value="{{ $quote['impressions'] }}" @checked((int) old('impressions') === $quote['impressions']) required>
                            {{ __('ads.pack', ['count' => number_format($quote['impressions'])]) }}
                            @if($quote['discount_percent'] > 0)
                                <span class="text-[var(--color-text-muted)]">{{ __('ads.discount_off', ['percent' => $quote['discount_percent']]) }}</span>
                            @endif
                        </span>
                        <span class="font-semibold">{{ number_format($quote['price_cents'] / 100, 2) }} EUR</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div>
            <label class="label">{{ __('ads.link') }}</label>
            <input name="link" type="url" value="{{ old('link') }}" class="input" required maxlength="500" placeholder="https://profitshare.bg/l/4042825">
        </div>
        <div>
            <label class="label">{{ __('ads.desktop_image') }}</label>
            <input name="desktop_image" type="file" accept="image/*" class="input" required>
        </div>
        <div x-show="phoneSpots.includes(spot)" x-cloak>
            <label class="label">{{ __('ads.mobile_image') }}</label>
            <input name="mobile_image" type="file" accept="image/*" class="input" :disabled="!phoneSpots.includes(spot)">
            <p class="mt-1 text-[0.8125rem] text-[var(--color-text-muted)]">{{ __('ads.mobile_hint') }}</p>
        </div>
        <button type="submit" class="btn-primary">{{ __('ads.pay') }}</button>
    </form>
</div>
@endsection
