@extends('layouts.app')

@section('title', __('messages.top_up'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-8">
    <h1 class="text-2xl font-bold">{{ __('messages.top_up') }}</h1>
    <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('messages.wallet_minimum', ['amount' => $minimum]) }}</p>
    <p class="mt-4 text-sm">{{ __('messages.balance') }}: <strong>{{ \App\Support\Money::euros((int) auth()->user()->wallet_balance_cents) }}</strong></p>

    <div class="mt-6 flex flex-wrap gap-2">
        @foreach($presets as $preset)
            <a href="{{ route('wallet.show', ['amount' => $preset / 100]) }}" class="btn-secondary">{{ \App\Support\Money::euros($preset) }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('wallet.show') }}" class="card mt-6 space-y-4 p-6">
        <label class="block text-sm font-medium" for="amount">{{ __('messages.wallet_custom_amount') }}</label>
        <input id="amount" name="amount" value="{{ $amountInput }}" inputmode="decimal" class="input w-full" placeholder="30">
        <button type="submit" class="btn-secondary">{{ __('messages.wallet_show_total') }}</button>
    </form>

    @if($quote)
        <form method="POST" action="{{ route('wallet.checkout') }}" class="card mt-6 space-y-4 p-6">
            @csrf
            <input type="hidden" name="amount" value="{{ \App\Support\Money::amount($amount) }}">
            <p class="text-lg font-semibold">{{ $quoteLabel }}</p>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="company_invoice" value="1" @checked(old('company_invoice', $profile?->customer_type === 'b2b'))>
                {{ __('messages.wallet_company_invoice') }}
            </label>

            <div class="space-y-3">
                <input name="customer_name" value="{{ old('customer_name', $profile?->customer_name) }}" class="input w-full" placeholder="{{ __('admin.company_name') }}">
                <input name="eik" value="{{ old('eik', $profile?->eik) }}" class="input w-full" placeholder="{{ __('admin.company_eik') }}" inputmode="numeric">
                <input name="vat_number" value="{{ old('vat_number', $profile?->vat_number) }}" class="input w-full" placeholder="{{ __('admin.company_vat_number') }}">
                <input name="mol" value="{{ old('mol', $profile?->mol) }}" class="input w-full" placeholder="{{ __('admin.company_mol') }}">
                <input name="address" value="{{ old('address', $profile?->address) }}" class="input w-full" placeholder="{{ __('admin.company_address') }}">
                <input name="country_code" value="{{ old('country_code', $profile?->country_code ?: 'BG') }}" class="input w-full" maxlength="2">
            </div>

            <button type="submit" class="btn-primary w-full">{{ __('messages.wallet_pay') }}</button>
        </form>
    @endif
</div>
@endsection
