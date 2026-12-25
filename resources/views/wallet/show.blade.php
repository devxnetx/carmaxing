@extends('layouts.app')

@section('title', __('messages.top_up'))

@section('content')
<div
    class="mx-auto max-w-lg px-4 py-5 lg:py-8"
    x-data="{
        amount: @js($amountInput),
        method: @js(old('method', $card ? 'card' : 'bank_transfer')),
        rate: @js($rate),
        min: @js($minimumCents),
        max: @js($maximumCents),
        get net() { const n = Number(String(this.amount).replace(/\s/g, '').replace(',', '.')); return Number.isFinite(n) ? Math.round(n * 100) : 0 },
        get vat() { return Math.round(this.net * this.rate / 100) },
        get valid() { return this.net >= this.min && this.net <= this.max },
        euro(cents) { return '€' + (cents / 100).toFixed(2) },
    }"
>
    <h1 class="page-title">{{ __('messages.top_up') }}</h1>
    <p class="page-lead">{{ __('messages.wallet_lead') }}</p>
    <p class="mt-4 text-sm">{{ __('messages.balance') }}: <strong>{{ \App\Support\Money::euros((int) auth()->user()->wallet_balance_cents) }}</strong></p>

    @foreach($proformas as $proforma)
        <a href="{{ route('wallet.proforma', $proforma) }}" class="card mt-4 flex items-center justify-between gap-3 p-4 text-sm">
            <span>
                <span class="block font-semibold">{{ __('messages.wallet_proforma') }} {{ $proforma->proforma_number }}</span>
                <span class="block text-[var(--color-text-muted)]">{{ __('messages.wallet_proforma_waiting', ['date' => $proforma->expires_at?->timezone('Europe/Sofia')->format('d.m.Y')]) }}</span>
            </span>
            <span class="shrink-0 font-bold">{{ \App\Support\Money::euros((int) $proforma->gross_cents) }}</span>
        </a>
    @endforeach

    @if(! $card && ! $bank)
        <div class="card mt-6 p-4 text-sm sm:p-6">{{ __('messages.wallet_seller_incomplete') }}</div>
    @else
        <form method="POST" action="{{ route('wallet.checkout') }}" class="card mt-6 space-y-6 p-4 sm:p-6">
            @csrf

            <div>
                <label class="label" for="amount">{{ __('messages.wallet_amount_label') }}</label>
                <div class="mb-3 grid grid-cols-4 gap-2">
                    @foreach($presets as $preset)
                        <button
                            type="button"
                            class="rounded-lg border px-2 py-2.5 text-sm font-semibold"
                            :class="net === {{ $preset }} ? 'border-brand-600 bg-[var(--color-accent-soft)] text-brand-600' : 'border-[var(--color-border)]'"
                            :aria-pressed="net === {{ $preset }}"
                            @click="amount = '{{ $preset / 100 }}'"
                        >€{{ $preset / 100 }}</button>
                    @endforeach
                </div>
                <input id="amount" name="amount" x-model="amount" value="{{ $amountInput }}" inputmode="decimal" autocomplete="off" class="input w-full" aria-describedby="amount-hint">
                <p id="amount-hint" class="mt-2 text-xs text-[var(--color-text-muted)]" :class="! valid && 'text-red-600'">{{ __('messages.wallet_limits', ['min' => $minimum, 'max' => \App\Support\Money::euros($maximumCents)]) }}</p>
            </div>

            <fieldset>
                <legend class="label">{{ __('messages.wallet_method') }}</legend>
                <div class="space-y-2">
                    @if($card)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="method === 'card' ? 'border-brand-600' : 'border-[var(--color-border)]'">
                            <input type="radio" name="method" value="card" x-model="method" class="mt-1">
                            <span class="text-sm">
                                <span class="block font-semibold">{{ __('messages.wallet_method_card') }}</span>
                                <span class="block text-[var(--color-text-muted)]">{{ __('messages.wallet_method_card_hint') }}</span>
                            </span>
                        </label>
                    @endif
                    @if($bank)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="method === 'bank_transfer' ? 'border-brand-600' : 'border-[var(--color-border)]'">
                            <input type="radio" name="method" value="bank_transfer" x-model="method" class="mt-1">
                            <span class="text-sm">
                                <span class="block font-semibold">{{ __('messages.wallet_method_bank') }}</span>
                                <span class="block text-[var(--color-text-muted)]">{{ __('messages.wallet_method_bank_hint') }}</span>
                            </span>
                        </label>
                    @endif
                </div>
            </fieldset>

            @if($private)
                <div class="space-y-4">
                    <div>
                        <label class="label" for="billing-name">{{ __('messages.wallet_billing_name') }}</label>
                        <input id="billing-name" name="name" value="{{ old('name', $billing['name']) }}" autocomplete="name" maxlength="190" required class="input w-full">
                    </div>
                    <div>
                        <label class="label" for="billing-address">{{ __('messages.wallet_billing_address') }}</label>
                        <input id="billing-address" name="address" value="{{ old('address', $billing['address']) }}" autocomplete="street-address" maxlength="190" required class="input w-full" placeholder="{{ __('messages.wallet_billing_address_hint') }}">
                    </div>
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="start_now" value="1" required class="mt-1" @checked(old('start_now'))>
                        <span>{{ __('messages.wallet_start_now') }}</span>
                    </label>
                </div>
            @endif

            <dl class="space-y-1.5 border-t border-[var(--color-border)] pt-4 text-sm">
                <div class="flex justify-between"><dt>{{ __('messages.wallet_goes_to_balance') }}</dt><dd x-text="euro(net)"></dd></div>
                @if($rate > 0)
                    <div class="flex justify-between"><dt>{{ __('messages.invoice_vat') }} {{ $rate }}%</dt><dd x-text="euro(vat)"></dd></div>
                @endif
                <div class="flex justify-between text-base font-bold"><dt>{{ __('messages.wallet_you_pay') }}</dt><dd x-text="euro(net + vat)"></dd></div>
            </dl>

            <button type="submit" class="btn-primary w-full" :disabled="! valid">
                <span x-show="method === 'card'">{{ __('messages.wallet_pay_card') }}</span>
                <span x-show="method === 'bank_transfer'" x-cloak>{{ __('messages.wallet_get_proforma') }}</span>
            </button>
        </form>
    @endif
</div>
@endsection
