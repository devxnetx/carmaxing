@extends('layouts.admin')

@section('title', __('admin.nav_campaign_prices'))

@section('content')
<div class="mx-auto w-full max-w-3xl">
    <h1 class="text-2xl font-bold">{{ __('ads.prices_heading') }}</h1>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('ads.prices_hint') }}</p>

    <form method="POST" action="{{ route('admin.campaign-prices.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <label class="label">{{ __('ads.cpm') }}</label>
            <input name="cpm" value="{{ old('cpm', $cpm) }}" class="input" inputmode="decimal" required>
        </div>
        <div>
            <label class="label">{{ __('ads.discount_step') }}</label>
            <input name="discount_step" type="number" min="0" max="30" value="{{ old('discount_step', $step) }}" class="input" required>
        </div>
        <button type="submit" class="btn-primary">{{ __('admin.plan_save') }}</button>
    </form>

    <div class="mt-8">
        <x-admin-table :headers="[__('ads.choose_pack'), __('ads.discount_step'), __('admin.plan_price')]">
            @foreach($quotes as $quote)
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3">{{ number_format($quote['impressions']) }}</td>
                    <td class="px-4 py-3">{{ $quote['discount_percent'] }}%</td>
                    <td class="px-4 py-3">{{ number_format($quote['price_cents'] / 100, 2) }} EUR</td>
                </tr>
            @endforeach
        </x-admin-table>
    </div>
</div>
@endsection
