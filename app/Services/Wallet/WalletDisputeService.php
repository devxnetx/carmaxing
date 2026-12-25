<?php

namespace App\Services\Wallet;

use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Models\User;
use App\Models\WalletDispute;
use Illuminate\Support\Facades\DB;

class WalletDisputeService
{
    public function __construct(private WalletRefundService $refunds) {}

    public function open(string $disputeId, int $amount, ?string $chargeId, ?string $paymentIntentId): void
    {
        if ($disputeId === '' || $amount < 1) {
            return;
        }

        if (WalletDispute::query()->where('stripe_dispute_id', $disputeId)->exists()) {
            return;
        }

        $invoice = $this->invoice($chargeId, $paymentIntentId);

        DB::transaction(function () use ($disputeId, $amount, $chargeId, $paymentIntentId, $invoice) {
            if (WalletDispute::query()->where('stripe_dispute_id', $disputeId)->lockForUpdate()->exists()) {
                return;
            }

            $user = $invoice ? User::query()->whereKey($invoice->user_id)->lockForUpdate()->first() : null;

            WalletDispute::query()->create([
                'stripe_dispute_id' => $disputeId,
                'user_id' => $user?->id,
                'invoice_id' => $invoice?->id,
                'amount_cents' => $amount,
                'status' => WalletDispute::OPEN,
                'stripe_charge_id' => $chargeId,
                'stripe_payment_intent_id' => $paymentIntentId,
            ]);

            if ($user) {
                $user->forceFill([
                    'wallet_hold_cents' => (int) $user->wallet_hold_cents + $amount,
                ])->save();
            }
        });

        StripeAlert::notify(
            'dispute_opened',
            $disputeId,
            $invoice
                ? 'A card dispute of '.number_format($amount / 100, 2, '.', '').' EUR is blocking wallet money for invoice '.$invoice->number.'.'
                : 'A card dispute of '.number_format($amount / 100, 2, '.', '').' EUR did not match an invoice.',
            $invoice?->user_id,
            $invoice?->id,
            $amount,
        );
    }

    public function close(string $disputeId, string $status): void
    {
        $dispute = WalletDispute::query()->where('stripe_dispute_id', $disputeId)->first();

        if (! $dispute || $dispute->status !== WalletDispute::OPEN) {
            return;
        }

        $won = in_array($status, ['won', 'warning_closed'], true);

        DB::transaction(function () use ($dispute, $won) {
            $locked = WalletDispute::query()->whereKey($dispute->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== WalletDispute::OPEN) {
                return;
            }

            if ($locked->user_id) {
                $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->first();

                if ($user) {
                    $user->forceFill([
                        'wallet_hold_cents' => max(0, (int) $user->wallet_hold_cents - (int) $locked->amount_cents),
                    ])->save();
                }
            }

            $locked->update(['status' => $won ? WalletDispute::WON : WalletDispute::LOST]);
        });

        $dispute->refresh();

        if (! $won && $dispute->status === WalletDispute::LOST) {
            // The refund service wants the total sent back so far, and part of it may be refunded already.
            $refunded = (int) Invoice::query()->whereKey($dispute->invoice_id)->value('refunded_gross_cents');
            $this->refunds->apply(
                (string) $dispute->stripe_charge_id,
                $refunded + (int) $dispute->amount_cents,
                'dispute_'.$dispute->stripe_dispute_id,
                $dispute->stripe_payment_intent_id,
                'Плащането е върнато от банката на клиента след оспорване',
            );
        }

        StripeAlert::notify(
            $won ? 'dispute_won' : 'dispute_lost',
            $disputeId,
            $won
                ? 'The dispute '.$disputeId.' was won. The wallet block was released.'
                : 'The dispute '.$disputeId.' was lost. The wallet was charged and a credit note was issued when an invoice matched.',
            $dispute->user_id,
            $dispute->invoice_id,
            (int) $dispute->amount_cents,
        );
    }

    private function invoice(?string $chargeId, ?string $paymentIntentId): ?Invoice
    {
        $chargeId = trim((string) $chargeId);
        $paymentIntentId = trim((string) $paymentIntentId);

        if ($chargeId === '' && $paymentIntentId === '') {
            return null;
        }

        return Invoice::query()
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
    }
}
