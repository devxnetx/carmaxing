@extends('layouts.admin')

@section('title', $campaign->exists ? __('admin.plan_edit') : __('ads.create'))

@section('content')
<div class="mx-auto w-full max-w-3xl">
    <a href="{{ route('admin.campaigns.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('ads.nav') }}</a>
    <h1 class="mt-4 text-2xl font-bold">{{ $campaign->exists ? $campaign->name : __('ads.create') }}</h1>

    <form
        method="POST"
        action="{{ $campaign->exists ? route('admin.campaigns.update', $campaign) : route('admin.campaigns.store') }}"
        enctype="multipart/form-data"
        class="mt-6 space-y-4"
        x-data="{
            type: @js(old('tracking_type', $campaign->tracking_type ?: 'affiliate')),
            spot: @js(old('spot', $campaign->exists ? $campaign->shownSpot()->value : '')),
            spots: @js(collect($spots)->map(fn ($spot) => ['value' => $spot->value, 'desktop' => $spot->desktopSizeLabel(), 'mobile' => $spot->hasMobile() ? $spot->mobileSizeLabel() : null])->values()),
            hint() {
                const match = this.spots.find((item) => item.value === this.spot);
                if (!match) return '';
                if (!match.mobile) {
                    return @js(__('ads.size_hint_desktop', ['desktop' => ':desktop'])).replace(':desktop', match.desktop);
                }
                return @js(__('ads.size_hint', ['desktop' => ':desktop', 'mobile' => ':mobile'])).replace(':desktop', match.desktop).replace(':mobile', match.mobile);
            },
            phone() {
                const match = this.spots.find((item) => item.value === this.spot);
                return !match || !!match.mobile;
            }
        }"
    >
        @csrf
        @if($campaign->exists) @method('PUT') @endif

        <div>
            <label class="label">{{ __('ads.heading') }}</label>
            <input name="name" value="{{ old('name', $campaign->name) }}" class="input" required maxlength="80">
        </div>
        <div>
            <label class="label">{{ __('ads.provider') }}</label>
            <input name="provider" value="{{ old('provider', $campaign->provider ?: 'profitshare') }}" class="input" required maxlength="80">
        </div>
        <div>
            <label class="label">{{ __('ads.spot') }}</label>
            <select name="spot" class="input" x-model="spot" required>
                <option value="">—</option>
                @foreach($spots as $spot)
                    <option value="{{ $spot->value }}">{{ $spot->label() }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-[var(--color-text-muted)]" x-show="hint()" x-text="hint()"></p>
        </div>
        <div>
            <label class="label">{{ __('ads.type') }}</label>
            <select name="tracking_type" class="input" x-model="type">
                <option value="affiliate">{{ __('ads.type_affiliate') }}</option>
                <option value="impressions">{{ __('ads.type_impressions') }}</option>
            </select>
        </div>
        <div x-show="type === 'impressions'" x-cloak>
            <label class="label">{{ __('ads.impression_limit') }}</label>
            <input name="impression_limit" type="number" min="1" value="{{ old('impression_limit', $campaign->impression_limit) }}" class="input" :disabled="type !== 'impressions'">
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label">{{ __('ads.starts') }}</label>
                <x-datetime-picker name="starts_at" :value="old('starts_at', $campaign->starts_at)" />
            </div>
            <div>
                <label class="label">{{ __('ads.ends') }}</label>
                <x-datetime-picker name="ends_at" :value="old('ends_at', $campaign->ends_at)" />
            </div>
        </div>
        <div>
            <label class="label">{{ __('ads.link') }}</label>
            <input name="link" type="url" value="{{ old('link', $campaign->shownLink()) }}" class="input" required maxlength="500" placeholder="https://profitshare.bg/l/4042825">
        </div>
        <div>
            <label class="label">{{ __('ads.priority') }}</label>
            <input name="priority" type="number" min="1" max="1000" value="{{ old('priority', $campaign->priority ?: 1) }}" class="input" required>
            <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('ads.priority_hint') }}</p>
        </div>
        <div>
            <label class="label">{{ __('ads.desktop_image') }}</label>
            <input name="desktop_image" type="file" accept="image/*" class="input" @required(! $campaign->desktop_image_path)>
        </div>
        <div x-show="phone()" x-cloak>
            <label class="label">{{ __('ads.mobile_image') }}</label>
            <input name="mobile_image" type="file" accept="image/*" class="input" :disabled="!phone()">
            <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('ads.mobile_hint') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_paused" value="1" @checked(old('is_paused', $campaign->is_paused))>
            {{ __('ads.paused') }}
        </label>
        <button type="submit" class="btn-primary">{{ $campaign->exists ? __('admin.plan_save') : __('ads.create') }}</button>
    </form>
</div>
@endsection
