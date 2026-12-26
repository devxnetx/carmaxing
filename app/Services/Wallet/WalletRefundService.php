<?php

namespace App\Services\Wallet;

use App\Mail\FiscalDocumentMail;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Accounting\FiscalDocument;
use App\Services\Accounting\FiscalNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class WalletRefundService
{
    public const DEFAULT_REASON = 'Връщане на неизползвана предплатена сума';

    public function __construct(
        private WalletLedger $ledger,
        private FiscalNumbers $numbers,
        private FiscalDocument $documents,
    ) {}

    /** A refund that Stripe reported. It may come from our admin or from the Stripe dashboard. */
    public function apply(string $chargeId, int $refundedGrossCumulative, string $refundId, ?string $paymentIntentId = null, ?string $reason = null): ?CreditNote
    {
        $paymentIntentId = trim((string) $paymentIntentId);

        if ($refundId === '' || $refundedGrossCumulative < 1 || ($chargeId === '' && $paymentIntentId === '')) {
            return null;
        }

        $invoice = Invoice::query()
            ->where(function ($query) use ($chargeId, $paymentIntentId) {
                if ($chargeId !== '') {
                    $query->where('stripe_charge_id', $chargeId);
                }

                if ($paymentIntentId !== '') {
                    $chargeId === ''
                        ? $query->where('stripe_payment_intent_id', $paymentIntentId)
                        : $query->orWhere('stripe_payment_intent_id', $paymentIntentId);
                }
            })
            ->first();

        if (! $invoice || (int) $invoice->gross_cents < 1) {
            StripeAlert::notify(
                'unmatched_refund',
                $refundId,
                'Stripe refund '.$refundId.' did not match an invoice. Charge '.$chargeId.'. Payment '.$paymentIntentId.'.',
                null,
                null,
                $refundedGrossCumulative,
            );

            return null;
        }

        return $this->issue($invoice, $refundedGrossCumulative, [
            'stripe_refund_id' => $refundId,
            'stripe_charge_id' => $chargeId !== '' ? $chargeId : $invoice->stripe_charge_id,
            'reason' => $reason,
        ]);
    }

    /**
     * Issues one credit note for the part of the total that has no credit note yet.
     * Calling it again with the same total does nothing.
     *
     * @param  array{stripe_refund_id?: ?string, stripe_charge_id?: ?string, bank_reference?: ?string, reason?: ?string}  $details
     */
    public function issue(Invoice $invoice, int $refundedGrossCumulative, array $details): ?CreditNote
    {
        $note = DB::transaction(function () use ($invoice, $refundedGrossCumulative, $details) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $refundId = $details['stripe_refund_id'] ?? null;

            if ($refundId && CreditNote::query()->where('stripe_refund_id', $refundId)->exists()) {
                return null;
            }

            $delta = min($refundedGrossCumulative, (int) $locked->gross_cents) - (int) $locked->refunded_gross_cents;

            if ($delta < 1) {
                return null;
            }

            [$net, $vat] = $this->split($locked, $delta);
            $created = CreditNote::query()->create([
                'invoice_id' => $locked->id,
                'user_id' => $locked->user_id,
                'number' => $this->numbers->next((bool) $locked->is_test),
                'issue_date' => now()->timezone('Europe/Sofia')->toDateString(),
                'issued_at' => now(),
                'net_cents' => $net,
                'vat_rate' => $locked->vat_rate,
                'vat_cents' => $vat,
                'gross_cents' => $delta,
                'seller' => [
                    ...CompanySetting::current()->seller(),
                    // The note corrects a VAT invoice, so it carries that invoice's VAT number.
                    'vat' => (string) ($locked->seller['vat'] ?? ''),
                ],
                'reason' => ($details['reason'] ?? null) ?: self::DEFAULT_REASON,
                'stripe_refund_id' => $refundId,
                'stripe_charge_id' => $details['stripe_charge_id'] ?? null,
                'bank_reference' => $details['bank_reference'] ?? null,
                'is_test' => (bool) $locked->is_test,
            ]);

            if ($net >= 1) {
                $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();
                $this->ledger->debitAllowingNegative($user, $net, WalletTransaction::REFUND, 'Кредитно известие '.$created->number, [
                    'invoice_id' => $locked->id,
                    'credit_note_id' => $created->id,
                    'is_test' => (bool) $locked->is_test,
                ]);
            }

            $locked->forceFill([
                'refunded_gross_cents' => (int) $locked->refunded_gross_cents + $delta,
            ])->save();

            return $created;
        });

        if (! $note) {
            return null;
        }

        $this->email($note);
        $balance = (int) User::query()->whereKey($note->user_id)->value('wallet_balance_cents');

        if ($balance < 0) {
            StripeAlert::notify(
                'negative_balance',
                $note->number,
                'Invoice '.$invoice->number.' was refunded and the wallet is now '.$balance.' cents. Spending stays blocked until the balance is positive.',
                (int) $note->user_id,
                (int) $note->invoice_id,
                $balance,
            );
        }

        return $note;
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
            $locale = $invoice->user?->preferredLocale() ?? 'bg';

            Mail::to($invoice->customer_email)->locale($locale)->send(new FiscalDocumentMail(
                $this->documents->creditNotePdf($note),
                $this->documents->creditNoteName($note),
                __('messages.wallet_credit_note_subject', ['number' => $note->number], $locale),
            ));
            $note->forceFill(['mail_failed_at' => null])->save();
        } catch (\Throwable $exception) {
            report($exception);
            $note->forceFill(['mail_failed_at' => now()])->save();
        }
    }

    public function send(CreditNote $note): void
    {
        $this->email($note);
    }
}
