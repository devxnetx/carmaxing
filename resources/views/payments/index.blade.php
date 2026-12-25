@extends('layouts.app')

@section('title', __('messages.payment_history'))

@section('content')
<div class="mx-auto max-w-3xl px-4 py-5 lg:py-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="page-title">{{ __('messages.payment_history') }}</h1>
            <a href="{{ route('spending.index') }}" class="mt-2 inline-block text-sm font-semibold text-brand-600">{{ __('messages.spending_history') }}</a>
        </div>
        @if(\App\Support\ActingProfile::canUseWallet())
            <a href="{{ route('wallet.show') }}" class="btn-primary">{{ __('messages.top_up') }}</a>
        @endif
    </div>

    <div class="mt-6 space-y-3">
        @foreach($proformas as $proforma)
            <article class="card p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">{{ __('messages.wallet_proforma') }} {{ $proforma->proforma_number }}</h2>
                        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.wallet_proforma_waiting', ['date' => $proforma->expires_at?->timezone('Europe/Sofia')->format('d.m.Y')]) }}</p>
                    </div>
                    <p class="shrink-0 font-bold">{{ \App\Support\Money::euros((int) $proforma->gross_cents) }}</p>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('wallet.proforma', $proforma) }}" class="btn-primary">{{ __('messages.wallet_bank_details') }}</a>
                    <a href="{{ route('wallet.proforma.pdf', $proforma) }}" class="btn-secondary">{{ __('messages.wallet_proforma_download') }}</a>
                </div>
            </article>
        @endforeach

        @foreach($invoices as $invoice)
            <article class="card p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">{{ __('messages.wallet_topup_title') }}</h2>
                        <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                            {{ __('messages.invoice') }} {{ $invoice->number }} · {{ $invoice->isBankTransfer() ? __('messages.wallet_method_bank') : __('messages.wallet_method_card') }}
                        </p>
                    </div>
                    <p class="shrink-0 font-bold">{{ \App\Support\Money::euros((int) $invoice->gross_cents) }}</p>
                </div>
                <p class="mt-3 text-sm">{{ __('messages.payment_paid_on', ['date' => $invoice->issued_at?->timezone('Europe/Sofia')->format('d.m.Y')]) }}</p>
                @foreach($invoice->creditNotes as $note)
                    <p class="mt-1 text-sm">
                        {{ __('messages.wallet_refunded', ['amount' => \App\Support\Money::euros((int) $note->gross_cents)]) }}
                        <a href="{{ route('payments.credit-notes.download', $note) }}" class="font-semibold text-brand-600">{{ __('messages.wallet_credit_note_subject', ['number' => $note->number]) }}</a>
                    </p>
                @endforeach
                @if($invoice->refunds->contains(fn ($refund) => in_array($refund->status, \App\Models\WalletRefund::OPEN, true)))
                    <p class="mt-1 text-sm font-semibold">{{ __('messages.withdraw_waiting') }}</p>
                @endif
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <a href="{{ route('payments.topups.invoice', $invoice) }}" class="btn-secondary">{{ __('messages.payment_invoice') }}</a>
                    @if($desk->canWithdraw($invoice))
                        <a href="{{ route('payments.withdraw', $invoice) }}" class="btn-secondary">{{ __('messages.withdraw_button') }}</a>
                        <span class="text-xs text-[var(--color-text-muted)]">{{ __('messages.withdraw_until', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }} · {{ trans_choice('messages.withdraw_days', $invoice->refundDaysLeft(), ['count' => $invoice->refundDaysLeft()]) }}</span>
                    @elseif($invoice->customer_type === 'b2c' && ! $invoice->inRefundPeriod() && $invoice->remainingGrossCents() > 0 && ! $desk->openRefund($invoice))
                        <span class="text-xs text-[var(--color-text-muted)]">{{ __('messages.withdraw_over', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }}</span>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    @if($invoices->isEmpty() && $proformas->isEmpty())
        <div class="card p-8 text-center text-[var(--color-text-muted)]">{{ __('messages.payment_empty') }}</div>
    @endif
</div>
@endsection
