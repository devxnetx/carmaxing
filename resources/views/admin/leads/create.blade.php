@extends('layouts.admin')

@section('title', __('admin.add_lead'))

@section('content')
<div class="mx-auto w-full max-w-3xl">
    <div class="mb-6">
        <a href="{{ route('admin.leads.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('admin.nav_leads') }}</a>
        <h1 class="mt-2 text-2xl font-bold">{{ __('admin.add_lead') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.add_lead_help') }}</p>
    </div>

    <form method="POST" action="{{ route('admin.leads.store-manual') }}" class="card space-y-6 p-5 sm:p-6">
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="lead_name">
                    {{ __('admin.company') }} <span class="text-red-600" aria-hidden="true">*</span>
                </label>
                <input type="text" name="name" id="lead_name" class="input @error('name') border-red-500 @enderror" value="{{ old('name') }}" required maxlength="255" autocomplete="organization">
                @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="lead_email">
                    {{ __('admin.email') }} <span class="text-red-600" aria-hidden="true">*</span>
                </label>
                <input type="email" name="email" id="lead_email" class="input @error('email') border-red-500 @enderror" value="{{ old('email') }}" placeholder="{{ __('admin.lead_email_placeholder') }}" required maxlength="255" autocomplete="email">
                @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="lead_phone">{{ __('messages.phone') }}</label>
                <input type="text" name="phone" id="lead_phone" class="input @error('phone') border-red-500 @enderror" value="{{ old('phone') }}" maxlength="30" autocomplete="tel">
                @error('phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="lead_city">{{ __('admin.city') }}</label>
                <select name="city" id="lead_city" class="input @error('city') border-red-500 @enderror">
                    @include('admin.leads._city-options', ['placeholder' => __('messages.location_select_city'), 'selected' => old('city')])
                </select>
                @error('city')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="lead_website">{{ __('admin.website') }}</label>
                <input type="text" name="website" id="lead_website" class="input @error('website') border-red-500 @enderror" value="{{ old('website') }}" maxlength="255" placeholder="https://" autocomplete="url">
                @error('website')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="lead_address">{{ __('admin.address') }}</label>
                <input type="text" name="address" id="lead_address" class="input @error('address') border-red-500 @enderror" value="{{ old('address') }}" maxlength="255" autocomplete="street-address">
                @error('address')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="lead_description">{{ __('admin.lead_note') }}</label>
                <textarea name="description" id="lead_description" class="input min-h-28 @error('description') border-red-500 @enderror" maxlength="2000">{{ old('description') }}</textarea>
                @error('description')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-[var(--color-border)] pt-4">
            <a href="{{ route('admin.leads.index') }}" class="btn-secondary text-sm">{{ __('messages.cancel') }}</a>
            <button type="submit" class="btn-primary text-sm">{{ __('admin.add_lead') }}</button>
        </div>
    </form>
</div>
@endsection
