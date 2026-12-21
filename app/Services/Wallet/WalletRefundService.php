<?php

namespace App\Services\Wallet;

use App\Mail\FiscalDocumentMail;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Accounting\FiscalDocument;
use App\Services\Accounting\FiscalNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class WalletRefundService
{
    public function __construct(
        private WalletLedger $ledger,
        private FiscalNumbers $numbers,
        private FiscalDocument $documents,
    ) {}

    public function apply(string $chargeId, int $refundedGrossCumulative, string $refundId): void
    {
        if ($chargeId === '' || $refundId === '' || $refundedGrossCumulative < 1) {
            return;
        }

        if (CreditNote::query()->where('stripe_refund_id', $refundId)->exists()) {
            return;
        }

        $note = null;

        DB::transaction(function () use ($chargeId, $refundedGrossCumulative, $refundId, &$note) {
            if (CreditNote::query()->where('stripe_refund_id', $refundId)->lockForUpdate()->exists()) {
                return;
            }

            $invoice = Invoice::query()->where('stripe_charge_id', $chargeId)->lockForUpdate()->first();

            if (! $invoice || (int) $invoice->gross_cents < 1) {
                return;
            }

            $delta = $refundedGrossCumulative - (int) $invoice->refunded_gross_cents;

            if ($delta < 1) {
                return;
            }

            $delta = min($delta, (int) $invoice->gross_cents - (int) $invoice->refunded_gross_cents);
            [$net, $vat] = $this->split($invoice, $delta);
            $sofia = now()->timezone('Europe/Sofia');
            $created = CreditNote::query()->create([
                'invoice_id' => $invoice->id,
                'user_id' => $invoice->user_id,
                'number' => $this->numbers->next(),
                'issue_date' => $sofia->toDateString(),
                'issued_at' => $sofia,
                'net_cents' => $net,
                'vat_rate' => $invoice->vat_rate,
                'vat_cents' => $vat,
                'gross_cents' => $delta,
                'stripe_refund_id' => $refundId,
                'stripe_charge_id' => $chargeId,
            ]);

            if ($net >= 1) {
                $user = User::query()->whereKey($invoice->user_id)->lockForUpdate()->first();
                $this->ledger->debitAllowingNegative($user, $net, WalletTransaction::REFUND, 'Кредитно известие '.$created->number, [
                    'invoice_id' => $invoice->id,
                    'credit_note_id' => $created->id,
                ]);
            }

            $invoice->forceFill([
                'refunded_gross_cents' => (int) $invoice->refunded_gross_cents + $delta,
            ])->save();

            $note = $created;
        });

        if ($note) {
            $this->email($note);
        }
    }

    /** @return array{0: int, 1: int} */
    private function split(Invoice $invoice, int $deltaGross): array
    {
        $gross = max(1, (int) $invoice->gross_cents);
        $net = (int) round($deltaGross * (int) $invoice->net_cents / $gross);
        $vat = (int) round($deltaGross * (int) $invoice->vat_cents / $gross);
        $drift = $deltaGross - ($net + $vat);
        $vat += $drift;

        if ($vat < 0) {
            $net += $vat;
            $vat = 0;
        }

        return [max(0, $net), max(0, $vat)];
    }

    private function email(CreditNote $note): void
    {
        try {
            $note->loadMissing('invoice');
            $invoice = $note->invoice;
            $date = $note->issued_at?->timezone('Europe/Sofia')->format('Y-m-d') ?? now()->format('Y-m-d');

            Mail::to($invoice->customer_email)->send(new FiscalDocumentMail(
                $this->documents->creditNotePdf($note),
                $date.'_CN-'.$note->number.'.pdf',
                __('messages.wallet_credit_note_subject', ['number' => $note->number]),
            ));
        } catch (\Throwable) {
            // The credit note is already saved.
        }
    }
}
