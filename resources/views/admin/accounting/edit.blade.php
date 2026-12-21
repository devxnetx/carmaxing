@extends('layouts.admin')

@section('title', __('admin.accounting_heading'))

@section('content')
<div class="w-full max-w-2xl">
    <div class="mb-8">
        <h1 class="text-2xl font-bold">{{ __('admin.accounting_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.accounting_subtitle') }}</p>
    </div>

    <form method="POST" action="{{ route('admin.accounting.update') }}" class="card space-y-4 p-6">
        @csrf
        @method('PUT')

        @foreach([
            'company_name' => $settings->company_name,
            'company_eik' => $settings->company_eik,
            'company_vat_number' => $settings->company_vat_number,
            'company_mol' => $settings->company_mol,
            'company_address' => $settings->company_address,
            'company_bank_name' => $settings->company_bank_name,
            'company_iban' => $settings->company_iban,
            'nra_eshop_number' => $settings->nra_eshop_number,
            'virtual_pos_number' => $settings->virtual_pos_number,
            'accountant_email' => $settings->accountant_email,
        ] as $field => $value)
            <label class="block text-sm">
                <span class="font-medium">{{ __('admin.'.$field) }}</span>
                <input name="{{ $field }}" value="{{ old($field, $value) }}" class="input mt-1 w-full" @if($field === 'accountant_email') type="email" @endif>
                @error($field)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </label>
        @endforeach

        <label class="block text-sm">
            <span class="font-medium">{{ __('admin.vat_rate') }}</span>
            <input name="vat_rate" type="number" min="0" max="100" value="{{ old('vat_rate', $settings->vat_rate) }}" class="input mt-1 w-full">
            @error('vat_rate')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </label>

        <label class="flex items-center justify-between gap-4 text-sm">
            <span class="font-medium">{{ __('admin.accounting_vat') }}</span>
            <input type="hidden" name="vat_enabled" value="0">
            <input type="checkbox" name="vat_enabled" value="1" @checked((string) old('vat_enabled', $settings->vat_enabled ? '1' : '0') === '1')>
        </label>

        <label class="flex items-center justify-between gap-4 text-sm">
            <span class="font-medium">{{ __('admin.accounting_auto_send') }}</span>
            <input type="hidden" name="auto_send_monthly_report" value="0">
            <input type="checkbox" name="auto_send_monthly_report" value="1" @checked((string) old('auto_send_monthly_report', $settings->auto_send_monthly_report ? '1' : '0') === '1')>
        </label>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary">{{ __('messages.save') }}</button>
        </div>
    </form>
</div>
@endsection
