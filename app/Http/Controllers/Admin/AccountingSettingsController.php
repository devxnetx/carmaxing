<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\WalletTopup;
use App\Services\Accounting\VatTurnover;
use App\Services\Wallet\WalletTopupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountingSettingsController extends Controller
{
    public function __construct(
        private VatTurnover $turnover,
        private WalletTopupService $topups,
    ) {}

    public function edit(): View
    {
        $settings = CompanySetting::current();

        return view('admin.accounting.edit', [
            'settings' => $settings,
            'turnover' => $this->turnover->current(),
            'missing' => array_values(array_unique([
                ...$settings->missing(WalletTopup::CARD),
                ...($settings->bank_transfer_mode === CompanySetting::BANK_OFF ? [] : $settings->missing(WalletTopup::BANK_TRANSFER)),
            ])),
            'testMode' => CompanySetting::testMode(),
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
            'bank_transfer_mode' => ['sometimes', 'required', 'in:'.implode(',', [CompanySetting::BANK_STRIPE, CompanySetting::BANK_MANUAL, CompanySetting::BANK_OFF])],
            'vat_enabled' => ['required', 'boolean'],
            'vat_from' => ['nullable', 'date_format:Y-m-d'],
            'vat_rate' => ['required', 'integer', 'min:1', 'max:100'],
            'nra_eshop_number' => ['nullable', 'string', 'max:32'],
            'virtual_pos_number' => ['nullable', 'string', 'max:32'],
            'accountant_email' => ['required', 'email', 'max:255'],
            'auto_send_monthly_report' => ['required', 'boolean'],
        ]);

        $iban = strtoupper(str_replace(' ', '', (string) ($data['company_iban'] ?? '')));

        if ($iban !== '' && ! preg_match('/^[A-Z]{2}[A-Z0-9]{13,32}$/', $iban)) {
            return back()->withErrors(['company_iban' => __('admin.accounting_iban_invalid')])->withInput();
        }

        $settings = CompanySetting::current();
        $rate = $settings->rate();
        $settings->update([
            ...$data,
            'company_vat_number' => $data['company_vat_number'] ? strtoupper($data['company_vat_number']) : null,
            'company_iban' => $iban !== '' ? $iban : null,
            'vat_enabled' => $request->boolean('vat_enabled'),
            'auto_send_monthly_report' => $request->boolean('auto_send_monthly_report'),
        ]);

        // Open pro formas and card pages still show the old VAT, so nobody may pay them any more.
        $canceled = $settings->rate() === $rate ? 0 : $this->topups->cancelAllOpen();

        return redirect()->route('admin.accounting.edit')->with('success', $canceled > 0
            ? __('admin.accounting_saved_vat', ['count' => $canceled])
            : __('admin.accounting_saved'));
    }
}
