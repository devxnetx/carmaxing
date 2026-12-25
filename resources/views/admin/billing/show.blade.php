@extends('layouts.admin')

@section('title', __('messages.invoice').' '.$invoice->number)

@php
    $money = fn (int $cents) => \App\Support\Money::euros($cents);
    $time = fn ($date) => $date?->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i');
    $everything = \App\Support\Money::amount($refundable);
    $rows = array_filter([
        __('admin.billing_issued') => $time($invoice->issued_at),
        __('admin.billing_method') => $invoice->isBankTransfer() ? __('messages.wallet_method_bank') : __('messages.wallet_method_card'),
        __('admin.billing_order') => $invoice->order_number,
        __('admin.billing_transaction') => $invoice->transactionReference(),
        __('admin.billing_proforma') => $invoice->topup?->proforma_number,
        __('admin.billing_net') => $money((int) $invoice->net_cents),
        __('messages.invoice_vat') => (int) $invoice->vat_rate > 0 ? $invoice->vat_rate.'% · '.$money((int) $invoice->vat_cents) : __('admin.billing_no_vat'),
        __('admin.billing_stripe_fee') => $invoice->stripe_fee_cents !== null ? $money((int) $invoice->stripe_fee_cents) : null,
    ]);
@endphp

@section('content')
<div class="w-full max-w-5xl">
    <a href="{{ route('admin.billing.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('admin.nav_billing') }}</a>
    <div class="mt-3">
        <x-admin-heading :title="__('messages.invoice').' '.$invoice->number" :hint="$invoice->is_test ? __('admin.billing_test_hint') : null">
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('payments.topups.invoice', $invoice) }}" class="btn-primary">{{ __('messages.payment_invoice') }}</a>
                <form method="POST" action="{{ route('admin.billing.resend', $invoice) }}">@csrf<button type="submit" class="btn-secondary">{{ __('admin.resend_invoice') }}</button></form>
                @if($stripeUrl)<a href="{{ $stripeUrl }}" target="_blank" rel="noopener noreferrer" class="btn-secondary">{{ __('admin.billing_in_stripe') }}</a>@endif
            </div>
        </x-admin-heading>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <section class="card p-5">
            <div class="text-2xl font-bold">{{ $money((int) $invoice->gross_cents) }}</div>
            <dl class="mt-4 space-y-2 text-sm">
                @foreach($rows as $label => $value)
                    <div class="flex justify-between gap-4"><dt class="text-[var(--color-text-muted)]">{{ $label }}</dt><dd class="min-w-0 break-all text-right">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <div class="mt-4 border-t border-[var(--color-border)] pt-4 text-sm">
                <div class="font-medium">{{ $invoice->customer_name }}</div>
                <div class="mt-1 text-[var(--color-text-muted)]">
                    @if($invoice->customer_eik){{ __('messages.invoice_eik') }} {{ $invoice->customer_eik }} · @endif{{ $invoice->customer_address }}
                </div>
                <div class="mt-1 text-[var(--color-text-muted)]">{{ $invoice->customer_email }}</div>
                @if($invoice->user)
                    <a href="{{ route('admin.users.show', $invoice->user) }}" class="mt-2 inline-block text-brand-600 hover:underline">{{ __('admin.billing_open_customer') }}</a>
                    <div class="mt-1">{{ __('messages.balance') }}: {{ $money((int) $invoice->user->wallet_balance_cents) }}</div>
                @endif
            </div>
        </section>

        <section class="card p-5">
            <h2 class="text-lg font-semibold">{{ __('admin.billing_refund') }}</h2>
            @if(! $open && $invoice->inRefundPeriod() && $invoice->remainingGrossCents() > 0)
                <p class="mt-3 rounded-lg bg-[var(--color-surface-3)] p-3 text-sm">
                    <span class="font-semibold">{{ trans_choice('admin.billing_refund_days', $invoice->refundDaysLeft(), ['count' => $invoice->refundDaysLeft()]) }}</span>
                    · {{ __('admin.billing_refund_until', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }}
                </p>
            @endif
            @if($open)
                <p class="mt-2 text-sm">{{ $open->source === \App\Models\WalletRefund::WITHDRAWAL ? __('admin.billing_refund_withdrawal', ['date' => $time($open->created_at)]) : __('admin.billing_refund_unclear') }}</p>
                <p class="mt-3 text-2xl font-bold">{{ $money((int) $open->gross_cents) }}</p>
                @if($open->error)<p class="mt-2 text-sm text-red-600">{{ $open->error }}</p>@endif
                @if($open->canRetry())
                    <form method="POST" action="{{ route('admin.billing.refunds.complete', $open) }}" class="mt-4 space-y-4" x-data="{ sent: false }" @submit="sent = true">
                        @csrf
                        @if($byHand)
                            <label class="block text-sm">{{ __('admin.billing_bank_reference') }}
                                <input name="bank_reference" value="{{ old('bank_reference') }}" required maxlength="100" class="input mt-1 w-full">
                                <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('admin.billing_by_hand') }}</span>
                            </label>
                        @endif
                        <button type="submit" class="btn-primary w-full" :disabled="sent">{{ __('admin.billing_refund_send', ['amount' => $money((int) $open->gross_cents)]) }}</button>
                    </form>
                @endif
            @elseif(! $invoice->inRefundPeriod() && $invoice->remainingGrossCents() > 0)
                <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('admin.billing_refund_closed', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }}</p>
            @elseif($refundable < 1)
                <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $invoice->remainingGrossCents() === 0 ? __('admin.billing_refund_all_done') : __('admin.billing_refund_spent') }}</p>
            @else
                <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('admin.billing_refund_hint') }}</p>
                <form method="POST" action="{{ route('admin.billing.refund', $invoice) }}" class="mt-4 space-y-4" x-data="{ sent: false, all: @js(old('amount') === null || old('amount') === $everything) }" @submit="sent = true">
                    @csrf
                    <input type="hidden" name="amount" value="{{ $everything }}" :disabled="! all">
                    <div class="space-y-2 text-sm">
                        <label class="flex items-start gap-2"><input type="radio" :value="true" x-model.boolean="all" class="mt-1"><span>{{ __('admin.billing_refund_everything', ['amount' => $money($refundable)]) }}</span></label>
                        <label class="flex items-start gap-2"><input type="radio" :value="false" x-model.boolean="all" class="mt-1"><span>{{ __('admin.billing_refund_part') }}</span></label>
                    </div>
                    <label class="block text-sm" x-show="! all" x-cloak>{{ __('admin.billing_refund_amount') }}
                        <input name="amount" value="{{ old('amount') === $everything ? '' : old('amount') }}" required disabled :disabled="all" inputmode="decimal" class="input mt-1 w-full">
                        <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('admin.billing_refund_max', ['amount' => $money($refundable)]) }}</span>
                    </label>
                    @error('amount')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <label class="block text-sm">{{ __('admin.billing_refund_reason') }}
                        <input name="reason" value="{{ old('reason', \App\Services\Wallet\WalletRefundService::DEFAULT_REASON) }}" required maxlength="190" class="input mt-1 w-full">
                        <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('admin.billing_refund_reason_hint') }}</span>
                    </label>
                    @if($byHand)
                        <label class="block text-sm">{{ __('admin.billing_bank_reference') }}
                            <input name="bank_reference" value="{{ old('bank_reference') }}" required maxlength="100" class="input mt-1 w-full">
                            <span class="mt-1 block text-xs text-[var(--color-text-muted)]">{{ __('admin.billing_by_hand') }}</span>
                        </label>
                    @endif
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="confirmed" value="1" required class="mt-1">
                        <span>{{ $byHand ? __('admin.billing_refund_confirm_hand') : __('admin.billing_refund_confirm') }}</span>
                    </label>
                    <button type="submit" class="btn-primary w-full" :disabled="sent" x-text="all ? @js(__('admin.billing_refund_send', ['amount' => $money($refundable)])) : @js(__('admin.billing_refund_submit'))">{{ __('admin.billing_refund_send', ['amount' => $money($refundable)]) }}</button>
                </form>
            @endif

            @if($invoice->creditNotes->isNotEmpty())
                <div class="mt-6 border-t border-[var(--color-border)] pt-4">
                    <h3 class="text-sm font-semibold">{{ __('admin.billing_credit_notes') }}</h3>
                    @foreach($invoice->creditNotes as $note)
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <div>
                                <div class="font-medium">{{ $note->number }} · {{ $money((int) $note->gross_cents) }}</div>
                                <div class="text-xs text-[var(--color-text-muted)]">{{ implode(' · ', array_filter([$time($note->issued_at), $note->reason, $invoice->refunds->firstWhere('credit_note_id', $note->id)?->admin?->name])) }}</div>
                                @if($note->mail_failed_at)<div class="text-xs text-red-600">{{ __('admin.billing_mail_failed') }}</div>@endif
                            </div>
                            <div class="flex gap-2">
                                <x-admin-action icon="receipt" :href="route('payments.credit-notes.download', $note)">PDF</x-admin-action>
                                <form method="POST" action="{{ route('admin.billing.credit-notes.resend', $note) }}">@csrf<x-admin-action icon="send">{{ __('admin.resend_invoice') }}</x-admin-action></form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @php $failed = $invoice->refunds->where('status', \App\Models\WalletRefund::FAILED); @endphp
            @foreach($failed as $refund)
                <p class="mt-3 text-xs text-red-600">{{ __('admin.billing_refund_failed_row', ['date' => $time($refund->created_at), 'amount' => $money((int) $refund->gross_cents), 'error' => $refund->error]) }}</p>
            @endforeach
        </section>
    </div>
</div>
@endsection
