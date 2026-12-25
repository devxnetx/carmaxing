@extends('layouts.admin')

@section('title', __('admin.nav_billing'))

@php
    $money = fn (int $cents) => \App\Support\Money::euros($cents);
    $day = fn ($date) => $date?->copy()->timezone('Europe/Sofia')->format('d.m.Y');
@endphp

@section('content')
<div class="w-full">
    <x-admin-heading :title="__('admin.nav_billing')" :hint="__('admin.billing_hint')">
        <div class="flex flex-wrap gap-3">
            <form method="POST" action="{{ route('admin.billing.check-stripe') }}" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <button type="submit" class="btn-secondary" title="{{ __('admin.billing_check_hint') }}" :disabled="busy">{{ __('admin.billing_check') }}</button>
            </form>
            <a href="{{ route('admin.accounting.exports') }}" class="btn-secondary">{{ __('admin.nav_accounting_exports') }}</a>
        </div>
    </x-admin-heading>

    @if($testMode)
        <p class="card mb-6 border-l-4 border-l-amber-500 p-4 text-sm">{{ __('admin.billing_test_totals') }}</p>
    @endif

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        <x-admin-stat :label="__('admin.billing_stat_received')" :value="$money($stats['received'])" :note="$testMode ? __('admin.billing_this_month_test') : __('admin.billing_this_month')" />
        <x-admin-stat :label="__('admin.billing_stat_refunded')" :value="$money($stats['refunded'])" :note="$testMode ? __('admin.billing_this_month_test') : __('admin.billing_this_month')" />
        <x-admin-stat :label="__('admin.billing_stat_waiting')" :value="$money($stats['waiting'])" :note="trans_choice('admin.billing_stat_waiting_note', $proformas->count(), ['count' => $proformas->count()])" />
    </div>

    @if($refunds->isNotEmpty())
        <section class="card mb-6 border-l-4 border-l-red-600 p-4">
            <h2 class="font-semibold">{{ __('admin.billing_refunds_waiting') }}</h2>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.billing_refunds_waiting_hint') }}</p>
            <div class="mt-3 divide-y divide-[var(--color-border)]">
                @foreach($refunds as $refund)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div>
                            <div class="font-medium">{{ $refund->invoice->customer_name }} · {{ $money((int) $refund->gross_cents) }}</div>
                            <div class="text-[var(--color-text-muted)]">
                                {{ __('messages.invoice') }} {{ $refund->invoice->number }} ·
                                {{ __('admin.billing_refund_by', ['date' => $day($refund->created_at->copy()->addDays(14))]) }}
                            </div>
                            @if($refund->error)<div class="mt-1 text-red-600">{{ $refund->error }}</div>@endif
                        </div>
                        <a href="{{ route('admin.billing.show', $refund->invoice) }}" class="btn-primary text-sm">{{ __('admin.billing_open_refund') }}</a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($proformas->isNotEmpty())
        <section class="card mb-6 p-4">
            <h2 class="font-semibold">{{ __('admin.billing_proformas') }}</h2>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.billing_proformas_hint') }}</p>
            <div class="mt-3 divide-y divide-[var(--color-border)]">
                @foreach($proformas as $proforma)
                    <div class="py-3 text-sm" x-data="{ open: false }">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div class="font-medium">{{ $proforma->customer_name }} · {{ $money((int) $proforma->gross_cents) }}</div>
                                <div class="text-[var(--color-text-muted)]">
                                    {{ $proforma->proforma_number }} · {{ __('messages.wallet_bank_reference') }}: {{ $proforma->bank_details['reference'] ?? '—' }} · {{ __('admin.billing_valid_until', ['date' => $day($proforma->expires_at)]) }}
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-admin-action icon="receipt" :href="route('wallet.proforma.pdf', $proforma)">PDF</x-admin-action>
                                @if($proforma->needsManualConfirmation())
                                    <button type="button" class="btn-primary px-3 py-1.5 text-xs" @click="open = ! open" :aria-expanded="open">{{ __('admin.billing_mark_received') }}</button>
                                @endif
                                <form method="POST" action="{{ route('admin.billing.proformas.cancel', $proforma) }}" x-data @submit="if (! window.confirm(@js(__('admin.billing_proforma_cancel_confirm', ['number' => $proforma->proforma_number])))) $event.preventDefault()">
                                    @csrf
                                    <x-admin-action icon="x" tone="danger">{{ __('admin.billing_proforma_cancel') }}</x-admin-action>
                                </form>
                            </div>
                        </div>
                        @if($proforma->needsManualConfirmation())
                            <form x-show="open" x-cloak method="POST" action="{{ route('admin.billing.proformas.received', $proforma) }}" class="mt-3 flex flex-wrap items-end gap-3 rounded-lg bg-[var(--color-surface-3)] p-3">
                                @csrf
                                <label class="text-xs">{{ __('admin.billing_received_on') }}
                                    <input type="date" name="received_on" required max="{{ now('Europe/Sofia')->toDateString() }}" value="{{ now('Europe/Sofia')->toDateString() }}" class="input mt-1">
                                </label>
                                <label class="text-xs">{{ __('admin.billing_bank_reference') }}
                                    <input name="bank_reference" required maxlength="100" class="input mt-1">
                                </label>
                                <button type="submit" class="btn-primary text-sm">{{ __('admin.billing_received_submit') }}</button>
                                <p class="w-full text-xs text-[var(--color-text-muted)]">{{ __('admin.billing_received_hint', ['amount' => $money((int) $proforma->gross_cents)]) }}</p>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <x-admin-filters :action="route('admin.billing.index')">
        <label class="min-w-56 flex-1 text-xs">{{ __('admin.billing_search') }}
            <input name="q" value="{{ $search }}" class="input mt-1 w-full" placeholder="{{ __('admin.billing_search_hint') }}">
        </label>
        <label class="text-xs">{{ __('admin.billing_show') }}
            <select name="show" class="input mt-1">
                <option value="">{{ __('admin.billing_show_all') }}</option>
                <option value="card" @selected($show === 'card')>{{ __('messages.wallet_method_card') }}</option>
                <option value="bank" @selected($show === 'bank')>{{ __('messages.wallet_method_bank') }}</option>
                <option value="refundable" @selected($show === 'refundable')>{{ __('admin.billing_show_refundable') }}</option>
                <option value="refunded" @selected($show === 'refunded')>{{ __('admin.billing_show_refunded') }}</option>
                @if($stats['tests'])<option value="test" @selected($show === 'test')>{{ __('admin.billing_show_test') }}</option>@endif
            </select>
        </label>
    </x-admin-filters>

    @if($invoices->isEmpty())
        <div class="card p-8 text-sm text-[var(--color-text-muted)]">{{ $search !== '' || $show ? __('admin.billing_nothing_found') : __('admin.billing_empty') }}</div>
    @else
        <x-admin-table :headers="[__('messages.invoice'), __('admin.billing_customer'), __('admin.billing_method'), __('admin.billing_amount'), __('messages.status'), __('admin.billing_refund_period'), '']">
            @foreach($invoices as $invoice)
                <tr class="bg-[var(--color-surface)]">
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.billing.show', $invoice) }}" class="font-medium text-brand-600 hover:underline">{{ $invoice->number }}</a>
                        <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $day($invoice->issued_at) }}</div>
                    </td>
                    <td class="px-4 py-3">
                        <div class="font-medium">{{ $invoice->customer_name }}</div>
                        <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $invoice->customer_type === 'b2b' ? __('messages.invoice_eik').' '.$invoice->customer_eik : __('admin.billing_private') }}</div>
                    </td>
                    <td class="px-4 py-3">{{ $invoice->isBankTransfer() ? __('messages.wallet_method_bank') : __('messages.wallet_method_card') }}</td>
                    <td class="px-4 py-3 font-medium">{{ $money((int) $invoice->gross_cents) }}</td>
                    <td class="px-4 py-3">
                        @if($invoice->refunded_gross_cents > 0)
                            {{ $invoice->remainingGrossCents() === 0 ? __('admin.billing_status_refunded') : __('admin.billing_status_partly', ['amount' => $money((int) $invoice->refunded_gross_cents)]) }}
                        @else
                            {{ __('admin.billing_status_paid') }}
                        @endif
                        @if($invoice->is_test)<div class="mt-1 text-xs text-amber-700">{{ __('admin.billing_test') }}</div>@endif
                        @if($invoice->mail_failed_at)<div class="mt-1 text-xs text-red-600">{{ __('admin.billing_mail_failed') }}</div>@endif
                    </td>
                    <td class="px-4 py-3">
                        @if($invoice->remainingGrossCents() === 0)
                            —
                        @elseif($invoice->inRefundPeriod())
                            @php($left = $desk->refundable($invoice))
                            <div class="font-medium">{{ trans_choice('admin.billing_refund_days', $invoice->refundDaysLeft(), ['count' => $invoice->refundDaysLeft()]) }}</div>
                            <div class="mt-1 text-xs text-[var(--color-text-muted)]">{{ $left > 0 ? __('admin.billing_refund_left', ['amount' => $money($left)]) : __('admin.billing_refund_nothing_left') }}</div>
                        @else
                            <span class="text-[var(--color-text-muted)]">{{ __('admin.billing_refund_over', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right"><x-admin-action icon="receipt" :href="route('payments.topups.invoice', $invoice)">PDF</x-admin-action></td>
                </tr>
            @endforeach
        </x-admin-table>
        <div class="mt-4">{{ $invoices->links() }}</div>
    @endif
</div>
@endsection
