@extends('layouts.admin')

@section('title', __('admin.accounting_exports_heading'))

@php
    $money = fn (int $cents) => \App\Support\Money::euros($cents);
    $due = \Carbon\Carbon::create($year, $month, 15)->addMonthNoOverflow()->format('d.m.Y');
    $hasTests = $test['invoices']->isNotEmpty() || $test['notes']->isNotEmpty();
    $sales = $real['invoices']->isNotEmpty() || $real['notes']->isNotEmpty();
    $shown = $testMode ? $test : $real;
@endphp

@section('content')
<div class="w-full max-w-5xl">
    <x-admin-heading :title="__('admin.accounting_exports_heading')" :hint="__('admin.accounting_exports_help')" />

    <form method="GET" action="{{ route('admin.accounting.exports') }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
        <label class="text-xs">{{ __('admin.accounting_month') }}
            <select name="month" class="input mt-1">
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::create(2026, $m, 1)->locale(app()->getLocale())->isoFormat('MMMM') }}</option>
                @endfor
            </select>
        </label>
        <label class="w-28 text-xs">{{ __('admin.accounting_year') }}
            <input name="year" type="number" min="2020" max="2100" value="{{ $year }}" class="input mt-1 w-full">
        </label>
        <button type="submit" class="btn-secondary">{{ __('admin.accounting_open_month') }}</button>
    </form>

    @if($testMode)
        <p class="card mb-6 border-l-4 border-l-amber-500 p-4 text-sm">{{ __('admin.billing_test_totals') }}</p>
    @endif

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-admin-stat :label="__('admin.accounting_total')" :value="$money($shown['gross'])" :note="__('admin.accounting_count', ['invoices' => $shown['invoices']->count(), 'notes' => $shown['notes']->count()])" />
        <x-admin-stat :label="__('messages.invoice_vat')" :value="$money($shown['vat'])" :note="__('admin.accounting_net', ['amount' => $money($shown['net'])])" />
        <x-admin-stat :label="__('admin.billing_stat_refunded')" :value="$money($shown['refunded'])" />
        <x-admin-stat :label="__('admin.accounting_paid_out')" :value="$money($shown['paid_out'])" :note="__('admin.accounting_fees', ['amount' => $money($shown['fees'])])" />
    </div>

    @if($testMode)
        <div class="mb-6">
            @include('admin.accounting._test-package')
        </div>
    @endif

    <section class="card p-5">
        <h2 class="text-lg font-semibold">{{ __('admin.accounting_package') }}</h2>
        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm">
            <li>{{ __('admin.accounting_file_invoices') }}</li>
            <li>{{ __('admin.accounting_file_sales') }}</li>
            <li>{{ __('admin.accounting_file_balances') }}</li>
            <li>{{ __('admin.accounting_file_payouts') }}</li>
            <li>{{ __('admin.accounting_file_audit') }}</li>
        </ul>
        <p class="mt-3 rounded-lg bg-[var(--color-surface-3)] p-3 text-sm">{{ $sales ? __('admin.accounting_due', ['date' => $due]) : __($testMode ? 'admin.accounting_no_real_sales' : 'admin.accounting_no_sales') }}</p>
        @if($sales && ! $settings->nra_eshop_number)
            <p class="mt-3 text-sm text-red-600">{{ __('admin.accounting_no_eshop') }} <a href="{{ route('admin.accounting.edit') }}" class="underline">{{ __('admin.accounting_heading') }}</a></p>
        @endif
        <div class="mt-5 flex flex-wrap items-center gap-3">
            <a href="{{ route('admin.accounting.exports.download', ['year' => $year, 'month' => $month]) }}" class="btn-primary">{{ __('admin.accounting_download') }}</a>
            <form method="POST" action="{{ route('admin.accounting.exports.send') }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <button type="submit" class="btn-secondary">{{ __('admin.accounting_send_to', ['email' => $settings->accountant_email]) }}</button>
            </form>
        </div>
        <p class="mt-3 text-xs text-[var(--color-text-muted)]">{{ $settings->auto_send_monthly_report ? __('admin.accounting_auto_on') : __('admin.accounting_auto_off') }}</p>
    </section>

    @if($failedInvoices->isNotEmpty() || $failedNotes->isNotEmpty())
        <section class="card mt-6 p-5">
            <h2 class="font-semibold">{{ __('admin.invoice_mail_failed') }}</h2>
            <div class="mt-3 space-y-3">
                @foreach($failedInvoices as $invoice)
                    <form method="POST" action="{{ route('admin.billing.resend', $invoice) }}" class="flex items-center justify-between gap-3 text-sm">
                        @csrf
                        <span>{{ $invoice->number }} · {{ $invoice->customer_name }}</span>
                        <button type="submit" class="btn-secondary">{{ __('admin.resend_invoice') }}</button>
                    </form>
                @endforeach
                @foreach($failedNotes as $note)
                    <form method="POST" action="{{ route('admin.billing.credit-notes.resend', $note) }}" class="flex items-center justify-between gap-3 text-sm">
                        @csrf
                        <span>{{ $note->number }}</span>
                        <button type="submit" class="btn-secondary">{{ __('admin.resend_invoice') }}</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    <section class="card mt-6 p-5">
        <h2 class="font-semibold">{{ __('admin.stripe_alerts') }}</h2>
        <div class="mt-3 space-y-3">
            @forelse($alerts as $alert)
                <p class="text-sm"><span class="text-[var(--color-text-muted)]">{{ $alert->created_at?->timezone('Europe/Sofia')->format('d.m.Y') }}</span> {{ $alert->message }}</p>
            @empty
                <p class="text-sm text-[var(--color-text-muted)]">{{ __('admin.stripe_alerts_empty') }}</p>
            @endforelse
        </div>
    </section>

    @unless($testMode)
        <div class="mt-6">
            @include('admin.accounting._test-package')
        </div>
    @endunless
</div>
@endsection
