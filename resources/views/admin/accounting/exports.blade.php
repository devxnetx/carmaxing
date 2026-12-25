@extends('layouts.admin')

@section('title', __('admin.accounting_exports_heading'))

@section('content')
<div class="w-full max-w-2xl">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.accounting_exports_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.accounting_exports_help') }}</p>
        <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ __('admin.accounting_sample_help') }}</p>
        <p class="mt-2 text-sm">{{ __('admin.accountant_email') }}: {{ $settings->accountant_email }}</p>
    </div>

    <form method="POST" action="{{ route('admin.accounting.exports.send') }}" class="card space-y-4 p-6">
        @csrf
        <div class="grid grid-cols-2 gap-4">
            <label class="block text-sm">
                <span class="font-medium">{{ __('admin.accounting_year') }}</span>
                <input name="year" type="number" value="{{ old('year', $year) }}" class="input mt-1 w-full">
            </label>
            <label class="block text-sm">
                <span class="font-medium">{{ __('admin.accounting_month') }}</span>
                <input name="month" type="number" min="1" max="12" value="{{ old('month', $month) }}" class="input mt-1 w-full">
            </label>
        </div>
        <button type="submit" class="btn-primary">{{ __('admin.accounting_send') }}</button>
    </form>

    <form method="POST" action="{{ route('admin.accounting.exports.samples') }}" class="card mt-6 space-y-4 p-6">
        @csrf
        <input type="hidden" name="year" value="{{ $year }}">
        <input type="hidden" name="month" value="{{ $month }}">
        <button type="submit" class="btn-secondary">{{ __('admin.accounting_samples') }}</button>
    </form>

    <section class="card mt-6 space-y-4 p-6">
        <h2 class="font-semibold">{{ __('admin.stripe_alerts') }}</h2>
        @forelse($alerts as $alert)
            <p class="text-sm">{{ $alert->message }}</p>
        @empty
            <p class="text-sm text-[var(--color-text-muted)]">{{ __('admin.stripe_alerts_empty') }}</p>
        @endforelse
    </section>

    <section class="card mt-6 space-y-4 p-6">
        <h2 class="font-semibold">{{ __('admin.invoice_mail_failed') }}</h2>
        @forelse($failedInvoices as $invoice)
            <form method="POST" action="{{ route('admin.accounting.invoices.resend', $invoice) }}" class="flex items-center justify-between gap-3 text-sm">
                @csrf
                <span>{{ $invoice->number }}</span>
                <button type="submit" class="btn-secondary">{{ __('admin.resend_invoice') }}</button>
            </form>
        @empty
            <p class="text-sm text-[var(--color-text-muted)]">{{ __('admin.invoice_mail_none') }}</p>
        @endforelse
        @foreach($failedNotes as $note)
            <form method="POST" action="{{ route('admin.accounting.credit-notes.resend', $note) }}" class="flex items-center justify-between gap-3 text-sm">
                @csrf
                <span>{{ $note->number }}</span>
                <button type="submit" class="btn-secondary">{{ __('admin.resend_invoice') }}</button>
            </form>
        @endforeach
    </section>
</div>
@endsection
