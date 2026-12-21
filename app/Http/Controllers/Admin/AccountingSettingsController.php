<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountingSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.accounting.edit', [
            'settings' => CompanySetting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_eik' => ['required', 'digits:9'],
            'company_vat_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z]{2}[A-Za-z0-9]+$/', 'required_if:vat_enabled,1'],
            'company_mol' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'company_bank_name' => ['nullable', 'string', 'max:255'],
            'company_iban' => ['nullable', 'string', 'max:42'],
            'vat_enabled' => ['required', 'boolean'],
            'vat_rate' => ['required', 'integer', 'min:0', 'max:100'],
            'nra_eshop_number' => ['nullable', 'string', 'max:32'],
            'virtual_pos_number' => ['nullable', 'string', 'max:32'],
            'accountant_email' => ['required', 'email', 'max:255'],
            'auto_send_monthly_report' => ['required', 'boolean'],
        ]);

        $iban = strtoupper(str_replace(' ', '', (string) ($data['company_iban'] ?? '')));

        if ($iban !== '' && ! preg_match('/^[A-Z]{2}[A-Z0-9]{13,32}$/', $iban)) {
            return back()->withErrors(['company_iban' => __('admin.accounting_iban_invalid')])->withInput();
        }

        CompanySetting::current()->update([
            ...$data,
            'company_vat_number' => $data['company_vat_number'] ? strtoupper($data['company_vat_number']) : null,
            'company_iban' => $iban !== '' ? $iban : null,
            'vat_enabled' => $request->boolean('vat_enabled'),
            'auto_send_monthly_report' => $request->boolean('auto_send_monthly_report'),
        ]);

        return redirect()->route('admin.accounting.edit')->with('success', __('admin.accounting_saved'));
    }
}
