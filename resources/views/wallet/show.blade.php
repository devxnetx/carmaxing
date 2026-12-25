@extends('layouts.app')

@section('title', __('messages.top_up'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ __('messages.top_up') }}</h1>
    <p class="page-lead">{{ __('messages.wallet_minimum', ['amount' => $minimum]) }}</p>
    <p class="mt-4 text-sm">{{ __('messages.balance') }}: <strong>{{ \App\Support\Money::euros((int) auth()->user()->wallet_balance_cents) }}</strong></p>

    <div class="mt-6 flex flex-wrap gap-2">
        @foreach($presets as $preset)
            <a href="{{ route('wallet.show', ['amount' => $preset / 100]) }}" class="btn-secondary">{{ \App\Support\Money::euros($preset) }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route('wallet.show') }}" class="card mt-6 p-4 sm:p-6">
        <label class="label" for="amount">{{ __('messages.wallet_custom_amount') }}</label>
        <input id="amount" name="amount" value="{{ $amountInput }}" inputmode="decimal" class="input w-full" placeholder="30">
        <button type="submit" class="btn-secondary mt-4">{{ __('messages.wallet_show_total') }}</button>
    </form>

    @if($quote)
        <form method="POST" action="{{ route('wallet.checkout') }}" class="card mt-6 space-y-4 p-4 sm:p-6">
            @csrf
            <input type="hidden" name="amount" value="{{ \App\Support\Money::amount($amount) }}">
            <p class="section-title">{{ $quoteLabel }}</p>

            <button type="submit" class="btn-primary w-full">{{ __('messages.wallet_pay') }}</button>
        </form>
    @endif
</div>
@endsection
