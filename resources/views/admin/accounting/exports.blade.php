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
</div>
@endsection
