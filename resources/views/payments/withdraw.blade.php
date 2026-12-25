@extends('layouts.app')

@section('title', __('messages.withdraw_title'))

@section('content')
<div class="mx-auto max-w-lg px-4 py-5 lg:py-8">
    <h1 class="page-title">{{ __('messages.withdraw_title') }}</h1>
    <p class="page-lead">{{ __('messages.withdraw_lead', ['date' => $invoice->withdrawalDeadline()->format('d.m.Y')]) }}</p>

    <form method="POST" action="{{ route('payments.withdraw.store', $invoice) }}" class="card mt-6 space-y-4 p-4 sm:p-6">
        @csrf
        <p class="rounded-lg bg-[var(--color-surface-3)] p-4 text-sm">{{ __('messages.withdraw_statement', ['name' => $invoice->customer_name, 'number' => $invoice->number, 'date' => $invoice->issue_date?->format('d.m.Y')]) }}</p>
        <dl class="space-y-1.5 text-sm">
            <div class="flex justify-between gap-3"><dt>{{ __('messages.withdraw_amount') }}</dt><dd class="font-bold">{{ \App\Support\Money::euros($amount) }}</dd></div>
            <div class="flex justify-between gap-3"><dt>{{ __('messages.withdraw_email') }}</dt><dd class="min-w-0 break-words">{{ $invoice->customer_email }}</dd></div>
        </dl>
        <p class="text-sm text-[var(--color-text-muted)]">{{ __('messages.withdraw_spent_note') }}</p>
        <button type="submit" class="btn-primary w-full">{{ __('messages.withdraw_confirm') }}</button>
        <a href="{{ route('payments.index') }}" class="btn-secondary w-full">{{ __('messages.withdraw_keep') }}</a>
    </form>
</div>
@endsection
