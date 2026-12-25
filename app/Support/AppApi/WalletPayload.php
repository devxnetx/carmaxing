<?php

namespace App\Support\AppApi;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Services\Wallet\WalletRefundDesk;
use App\Support\Money;
use Illuminate\Support\Facades\URL;

/** Top-ups, invoices and pro formas as the phone app reads them. */
final class WalletPayload
{
    /** @return array<string, mixed> */
    public static function proforma(WalletTopup $topup): array
    {
        $bank = (array) $topup->bank_details;

        return [
            'id' => 'proforma-'.$topup->id,
            'topup_id' => $topup->id,
            'kind' => 'proforma',
            'plan_name' => __('messages.wallet_proforma'),
            'listing_title' => null,
            'number' => $topup->proforma_number,
            'price_label' => Money::euros((int) $topup->gross_cents),
            'state' => $topup->status,
            'paid_at' => null,
            'ends_at' => $topup->expires_at?->toIso8601String(),
            'bank' => [
                'holder' => (string) ($bank['holder'] ?? ''),
                'iban' => (string) ($bank['iban'] ?? ''),
                'bic' => (string) ($bank['bic'] ?? ''),
                'reference' => (string) ($bank['reference'] ?? ''),
            ],
            'pdf_url' => URL::temporarySignedRoute('wallet.proforma.pdf', now()->addHour(), $topup),
        ];
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $invoice): array
    {
        $desk = app(WalletRefundDesk::class);
        $canWithdraw = $desk->canWithdraw($invoice);

        return [
            'id' => 'invoice-'.$invoice->id,
            'invoice_id' => $invoice->id,
            'kind' => 'topup',
            'plan_name' => __('messages.wallet_topup_title'),
            'listing_title' => null,
            'price_label' => Money::euros((int) $invoice->gross_cents),
            'paid_at' => $invoice->issued_at?->toIso8601String(),
            'ends_at' => null,
            'state' => 'topup',
            'method' => $invoice->isBankTransfer() ? WalletTopup::BANK_TRANSFER : WalletTopup::CARD,
            'invoice_number' => $invoice->number,
            'invoice_url' => URL::temporarySignedRoute('payments.topups.invoice', now()->addHour(), $invoice),
            'credit_notes' => $invoice->creditNotes->map(fn (CreditNote $note) => [
                'id' => $note->id,
                'number' => $note->number,
                'amount_label' => Money::euros((int) $note->gross_cents),
                'url' => URL::temporarySignedRoute('payments.credit-notes.download', now()->addHour(), $note),
            ])->values()->all(),
            'refund_requested' => $invoice->refunds->contains(fn (WalletRefund $refund) => in_array($refund->status, WalletRefund::OPEN, true)),
            'can_withdraw' => $canWithdraw,
            'withdraw_until' => $canWithdraw ? $invoice->withdrawalDeadline()->toIso8601String() : null,
            'withdraw_days_left' => $canWithdraw ? $invoice->refundDaysLeft() : null,
            'withdraw_amount_label' => $canWithdraw ? Money::euros($desk->refundable($invoice)) : null,
            'withdraw_statement' => $canWithdraw ? __('messages.withdraw_statement', [
                'name' => $invoice->customer_name,
                'number' => $invoice->number,
                'date' => $invoice->issue_date?->format('d.m.Y'),
            ]) : null,
        ];
    }
}
