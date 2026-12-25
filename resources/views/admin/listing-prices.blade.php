@extends('layouts.admin')

@section('title', __('admin.nav_listing_prices'))

@section('content')
<div class="w-full max-w-3xl">
    <x-admin-heading :title="__('admin.nav_listing_prices')" :hint="__('admin.listing_prices_hint')" />

    <form method="POST" action="{{ route('admin.listing-prices.update') }}" class="card space-y-4 p-5">
        @csrf
        @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach(['bump' => $bump, 'renewal' => $renewal] as $field => $value)
                <label class="block text-sm">
                    <span class="font-medium">{{ __('admin.'.$field.'_price') }}</span>
                    <input name="{{ $field }}" value="{{ old($field, $value) }}" class="input mt-1 w-full" inputmode="decimal" required>
                    <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('admin.'.$field.'_price_hint') }}</span>
                    @error($field)<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
                </label>
            @endforeach
        </div>
        <p class="text-xs text-[var(--color-text-muted)]">{{ __('admin.prices_without_vat') }}</p>
        <div class="flex justify-end"><button type="submit" class="btn-primary">{{ __('messages.save') }}</button></div>
    </form>
</div>
@endsection
