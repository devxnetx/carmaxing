@extends('layouts.admin')

@section('title', __('admin.nav_listing_prices'))

@section('content')
<div class="mx-auto w-full max-w-3xl">
    <h1 class="text-2xl font-bold">{{ __('admin.nav_listing_prices') }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.listing_prices_hint') }}</p>

    <form method="POST" action="{{ route('admin.listing-prices.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <label class="label">{{ __('admin.bump_price') }}</label>
            <input name="bump" value="{{ old('bump', $bump) }}" class="input" inputmode="decimal" required>
        </div>
        <div>
            <label class="label">{{ __('admin.renewal_price') }}</label>
            <input name="renewal" value="{{ old('renewal', $renewal) }}" class="input" inputmode="decimal" required>
        </div>
        <button type="submit" class="btn-primary">{{ __('admin.plan_save') }}</button>
    </form>
</div>
@endsection
