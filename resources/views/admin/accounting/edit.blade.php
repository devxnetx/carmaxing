@extends('layouts.admin')

@section('title', __('admin.accounting_heading'))

@php
    $money = fn (int $cents) => \App\Support\Money::euros($cents);
    $vatOn = (string) old('vat_enabled', $settings->vat_enabled ? '1' : '0') === '1';
    $bank = old('bank_transfer_mode', $settings->bank_transfer_mode);
@endphp

@section('content')
<div class="w-full max-w-3xl">
    <x-admin-heading :title="__('admin.accounting_heading')" :hint="__('admin.accounting_subtitle')" />

    @if($testMode)
        <p class="card mb-6 border-l-4 border-l-amber-500 p-4 text-sm">{{ __('admin.accounting_test_mode') }}</p>
    @endif
    @if($missing !== [])
        <div class="card mb-6 border-l-4 border-l-red-600 p-4 text-sm">
            <p class="font-semibold">{{ $testMode ? __('admin.accounting_missing_test') : __('admin.accounting_missing') }}</p>
            <p class="mt-1">{{ implode(', ', array_map(fn ($field) => __('admin.'.$field), $missing)) }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.accounting.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <section class="card space-y-4 p-5" x-data="{ on: @js($vatOn) }">
            <div>
                <h2 class="text-lg font-semibold">{{ __('admin.vat_heading') }}</h2>
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.vat_hint') }}</p>
            </div>
            <div>
                <div class="flex flex-wrap justify-between gap-2 text-sm">
                    <span>{{ __('admin.vat_turnover', ['year' => $turnover['year']]) }}</span>
                    <span class="font-semibold">{{ __('admin.vat_turnover_of', ['turnover' => $money($turnover['turnover']), 'threshold' => $money($turnover['threshold'])]) }}</span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-[var(--color-surface-3)]" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $turnover['percent']) }}" aria-label="{{ __('admin.vat_turnover', ['year' => $turnover['year']]) }}">
                    <div class="h-full rounded-full {{ $turnover['percent'] >= 80 ? 'bg-red-600' : 'bg-brand-600' }}" style="width: {{ min(100, $turnover['percent']) }}%"></div>
                </div>
                <p class="mt-2 text-xs text-[var(--color-text-muted)]">{{ __('admin.vat_turnover_hint') }}</p>
            </div>
            <label class="flex items-start justify-between gap-4 rounded-lg border border-[var(--color-border)] p-4 text-sm">
                <span>
                    <span class="block font-semibold">{{ __('admin.accounting_vat') }}</span>
                    <span class="block text-[var(--color-text-muted)]" x-text="on ? @js(__('admin.vat_on')) : @js(__('admin.vat_off'))">{{ $vatOn ? __('admin.vat_on') : __('admin.vat_off') }}</span>
                </span>
                <span>
                    <input type="hidden" name="vat_enabled" value="0">
                    <input type="checkbox" name="vat_enabled" value="1" x-model="on" class="h-5 w-5" @checked($vatOn)>
                </span>
            </label>
            <div class="grid gap-4 sm:grid-cols-3" x-show="on" @unless($vatOn) x-cloak @endunless>
                @foreach(['company_vat_number' => 'text', 'vat_from' => 'date', 'vat_rate' => 'number'] as $field => $type)
                    <label class="block text-sm">
                        <span class="font-medium">{{ __('admin.'.$field) }}</span>
                        <input name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $field === 'vat_from' ? $settings->vat_from?->toDateString() : $settings->{$field}) }}" class="input mt-1 w-full">
                        @error($field)<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
                <p class="text-xs text-[var(--color-text-muted)] sm:col-span-3">{{ __('admin.vat_from_hint') }}</p>
            </div>
        </section>

        @foreach([
            ['admin.company_section', 'admin.company_section_hint', ['company_name', 'company_eik', 'company_mol', 'company_address']],
            ['admin.nra_section', 'admin.nra_section_hint', ['nra_eshop_number', 'virtual_pos_number']],
        ] as [$heading, $hint, $fields])
            <section class="card p-5">
                <h2 class="text-lg font-semibold">{{ __($heading) }}</h2>
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __($hint) }}</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach($fields as $field)
                        <label class="block text-sm">
                            <span class="font-medium">{{ __('admin.'.$field) }}</span>
                            <input name="{{ $field }}" value="{{ old($field, $settings->{$field}) }}" class="input mt-1 w-full">
                            @error($field)<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="card p-5" x-data="{ mode: @js($bank) }">
            <h2 class="text-lg font-semibold">{{ __('admin.bank_section') }}</h2>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.bank_section_hint') }}</p>
            <div class="mt-4 space-y-2">
                @foreach(['stripe', 'manual', 'off'] as $mode)
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm" :class="mode === '{{ $mode }}' ? 'border-brand-600' : 'border-[var(--color-border)]'">
                        <input type="radio" name="bank_transfer_mode" value="{{ $mode }}" x-model="mode" class="mt-1" @checked($bank === $mode)>
                        <span>
                            <span class="block font-semibold">{{ __('admin.bank_mode_'.$mode) }}</span>
                            <span class="block text-[var(--color-text-muted)]">{{ __('admin.bank_mode_'.$mode.'_hint') }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach(['company_bank_name', 'company_iban'] as $field)
                    <label class="block text-sm">
                        <span class="font-medium">{{ __('admin.'.$field) }}</span>
                        <input name="{{ $field }}" value="{{ old($field, $settings->{$field}) }}" class="input mt-1 w-full">
                        @error($field)<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </div>
        </section>

        <section class="card space-y-4 p-5">
            <h2 class="text-lg font-semibold">{{ __('admin.accountant_section') }}</h2>
            <label class="block text-sm">
                <span class="font-medium">{{ __('admin.accountant_email') }}</span>
                <input name="accountant_email" type="email" required value="{{ old('accountant_email', $settings->accountant_email) }}" class="input mt-1 w-full">
                @error('accountant_email')<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="flex items-center justify-between gap-4 text-sm">
                <span>{{ __('admin.accounting_auto_send') }}</span>
                <span>
                    <input type="hidden" name="auto_send_monthly_report" value="0">
                    <input type="checkbox" name="auto_send_monthly_report" value="1" class="h-5 w-5" @checked((string) old('auto_send_monthly_report', $settings->auto_send_monthly_report ? '1' : '0') === '1')>
                </span>
            </label>
        </section>

        <div class="flex justify-end"><button type="submit" class="btn-primary">{{ __('messages.save') }}</button></div>
    </form>
</div>
@endsection
