@extends('layouts.admin')

@section('title', __('admin.nav_campaign_prices'))

@section('content')
<div class="w-full max-w-3xl">
    <x-admin-heading :title="__('ads.prices_heading')" :hint="__('ads.prices_hint')" />

    <form method="POST" action="{{ route('admin.campaign-prices.update') }}" class="card space-y-4 p-5">
        @csrf
        @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block text-sm">
                <span class="font-medium">{{ __('ads.cpm') }}</span>
                <input name="cpm" value="{{ old('cpm', $cpm) }}" class="input mt-1 w-full" inputmode="decimal" required>
                @error('cpm')<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm">
                <span class="font-medium">{{ __('ads.discount_step') }}</span>
                <input name="discount_step" type="number" min="0" max="30" value="{{ old('discount_step', $step) }}" class="input mt-1 w-full" required>
                @error('discount_step')<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
            </label>
        </div>
        <p class="text-xs text-[var(--color-text-muted)]">{{ __('admin.prices_without_vat') }}</p>
        <div class="flex justify-end"><button type="submit" class="btn-primary">{{ __('messages.save') }}</button></div>
    </form>

    <div class="mt-8">
        <x-admin-table :headers="[__('ads.choose_pack'), __('ads.discount_step'), __('admin.plan_price')]">
            @foreach($quotes as $quote)
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3">{{ number_format($quote['impressions']) }}</td>
                    <td class="px-4 py-3">{{ $quote['discount_percent'] }}%</td>
                    <td class="px-4 py-3">{{ \App\Support\Money::euros((int) $quote['price_cents']) }}</td>
                </tr>
            @endforeach
        </x-admin-table>
    </div>
</div>
@endsection
