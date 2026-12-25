@extends('layouts.app')

@section('title', __('messages.wallet_proforma').' '.$topup->proforma_number)

@section('content')
@php
    $bank = (array) $topup->bank_details;
    $rows = array_filter([
        [__('messages.wallet_bank_holder'), $bank['holder'] ?? '', $bank['holder'] ?? ''],
        ['IBAN', trim(chunk_split($bank['iban'] ?? '', 4, ' ')), $bank['iban'] ?? ''],
        ['BIC', $bank['bic'] ?? '', $bank['bic'] ?? ''],
        [__('messages.wallet_bank_reference'), $bank['reference'] ?? '', $bank['reference'] ?? ''],
        [__('messages.wallet_bank_amount'), \App\Support\Money::euros((int) $topup->gross_cents), \App\Support\Money::amount((int) $topup->gross_cents)],
    ], fn ($row) => $row[1] !== '');
@endphp
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ __('messages.wallet_proforma') }} {{ $topup->proforma_number }}</h1>

    @if($topup->status === \App\Models\WalletTopup::CANCELED)
        <p class="page-lead">{{ __('messages.wallet_proforma_closed') }}</p>
        <a href="{{ route('wallet.show') }}" class="btn-primary mt-6">{{ __('messages.top_up') }}</a>
    @else
        <p class="page-lead">{{ __('messages.wallet_proforma_mail', ['date' => $topup->expires_at?->timezone('Europe/Sofia')->format('d.m.Y')]) }}</p>

        <div class="card mt-6 divide-y divide-[var(--color-border)]">
            @foreach($rows as [$label, $shown, $copied])
                <div class="flex items-center justify-between gap-3 p-4" x-data="{ copied: false }">
                    <div class="min-w-0">
                        <div class="text-xs text-[var(--color-text-muted)]">{{ $label }}</div>
                        <div class="font-semibold break-words">{{ $shown }}</div>
                    </div>
                    <button type="button" class="shrink-0 text-sm font-semibold text-brand-600" @click="navigator.clipboard.writeText(@js($copied)); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="! copied">{{ __('messages.wallet_copy') }}</span>
                        <span x-show="copied" x-cloak>{{ __('messages.wallet_copied') }}</span>
                    </button>
                </div>
            @endforeach
        </div>
        <p class="mt-3 text-sm text-[var(--color-text-muted)]">{{ __('messages.wallet_proforma_note') }}</p>

        <div class="mt-6 space-y-3">
            <a href="{{ route('wallet.proforma.pdf', $topup) }}" class="btn-primary w-full">{{ __('messages.wallet_proforma_download') }}</a>
            <form method="POST" action="{{ route('wallet.proforma.cancel', $topup) }}">
                @csrf
                <button type="submit" class="btn-secondary w-full">{{ __('messages.wallet_proforma_cancel') }}</button>
            </form>
        </div>
    @endif
</div>
@endsection
