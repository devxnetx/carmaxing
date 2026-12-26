<?php

namespace App\Services\Wallet;

use App\Mail\TeamNoticeMail;
use App\Mail\WithdrawalMail;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Models\User;
use App\Models\WalletRefund;
use App\Services\Promotions\PromotionCheckoutException;
use App\Support\Money;
use App\Support\WebsiteManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Stripe\Exception\InvalidRequestException;

/**
 * Sends money back for balance that was not spent.
 * While a refund is open, its part of the balance is on hold and can't be spent.
 */
class WalletRefundDesk
{
    public function __construct(
        private WalletCheckoutGateway $gateway,
        private WalletRefundService $refunds,
    ) {}

    /** The most that can go back for this invoice now, with VAT: never more than what is still unspent. */
    public function refundable(Invoice $invoice, ?User $user = null): int
    {
        $user ??= $invoice->user;

        if (! $user || $invoice->is_sample) {
            return 0;
        }

        $remainingGross = $invoice->remainingGrossCents();
        $remainingNet = (int) $invoice->net_cents - (int) CreditNote::query()->where('invoice_id', $invoice->id)->sum('net_cents');
        $free = max(0, (int) $user->wallet_balance_cents - (int) $user->wallet_hold_cents);

        if ($remainingGross < 1 || $remainingNet < 1 || $free < 1) {
            return 0;
        }

        if ($free >= $remainingNet) {
            return $remainingGross;
        }

        return min($remainingGross, (int) floor($free * (int) $invoice->gross_cents / (int) $invoice->net_cents));
    }

    public function canWithdraw(Invoice $invoice): bool
    {
        return $invoice->inWithdrawalPeriod()
            && ! $this->openRefund($invoice)
            && $this->refundable($invoice) > 0;
    }

    /** A private person withdraws within 14 days. The money leaves after an admin confirms it. */
    public function withdraw(Invoice $invoice): WalletRefund
    {
        if (! $invoice->inWithdrawalPeriod()) {
            throw new PromotionCheckoutException('withdraw_closed');
        }

        $refund = $this->reserve($invoice, null, WalletRefund::WITHDRAWAL, WalletRefund::REQUESTED, 'Отказ от договора в 14-дневния срок');
        $refund->load('invoice');

        try {
            Mail::to($invoice->customer_email)->locale($invoice->user?->preferredLocale() ?? 'bg')->send(new WithdrawalMail($refund));
        } catch (\Throwable $exception) {
            report($exception);
            StripeAlert::notify('withdrawal_mail_failed', 'refund-'.$refund->id, 'Потвърждението за отказ по фактура '.$invoice->number.' не беше изпратено. Изпратете го на клиента днес.', (int) $invoice->user_id, $invoice->id);
        }

        try {
            $words = ['number' => $invoice->number, 'amount' => Money::euros((int) $refund->gross_cents)];
            $locale = WebsiteManager::locale();

            Mail::to(WebsiteManager::email())->locale($locale)->send(new TeamNoticeMail(
                __('emails.team.withdrawal_subject', $words, $locale),
                __('emails.team.withdrawal_title', [], $locale),
                __('emails.team.withdrawal_text', $words, $locale),
                route('admin.billing.show', $invoice),
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $refund;
    }

    /**
     * What goes back to a person who deletes the account, and what is lost.
     * A top-up still inside its 14 days goes back by itself. The rest follows the refund rules.
     *
     * @return array{invoices: list<Invoice>, refund_cents: int, lost_cents: int}
     */
    public function closingPlan(User $user): array
    {
        $copy = clone $user;
        $invoices = [];
        $total = 0;

        foreach (Invoice::query()->where('user_id', $user->id)->with('user')->orderByDesc('id')->get() as $invoice) {
            if (! $invoice->inWithdrawalPeriod() || $this->openRefund($invoice)) {
                continue;
            }

            $gross = $this->refundable($invoice, $copy);

            if ($gross < 1) {
                continue;
            }

            $invoices[] = $invoice;
            $total += $gross;
            $copy->wallet_hold_cents = (int) $copy->wallet_hold_cents + $this->holdFor($invoice, $gross, $copy);
        }

        return [
            'invoices' => $invoices,
            'refund_cents' => $total,
            'lost_cents' => max(0, (int) $copy->wallet_balance_cents - (int) $copy->wallet_hold_cents),
        ];
    }

    /** Only starting a refund has a deadline. One that was asked for in time can still be completed later. */
    public function refund(Invoice $invoice, int $grossCents, string $reason, User $admin, ?string $bankReference = null): WalletRefund
    {
        if (! $invoice->inRefundPeriod()) {
            throw new PromotionCheckoutException('refund_closed');
        }

        if ($this->needsBankReference($invoice) && trim((string) $bankReference) === '') {
            throw new PromotionCheckoutException('refund_bank_reference');
        }

        $refund = $this->reserve($invoice, $grossCents, WalletRefund::ADMIN, WalletRefund::PROCESSING, $reason, $admin);

        return $this->send($refund, $bankReference);
    }

    public function complete(WalletRefund $refund, User $admin, ?string $bankReference = null): WalletRefund
    {
        if ($this->needsBankReference($refund->invoice) && trim((string) $bankReference) === '') {
            throw new PromotionCheckoutException('refund_bank_reference');
        }

        $claimed = WalletRefund::query()
            ->whereKey($refund->id)
            ->where(fn ($query) => $query
                ->where('status', WalletRefund::REQUESTED)
                ->orWhere(fn ($query) => $query->where('status', WalletRefund::PROCESSING)->whereNotNull('error')))
            ->update(['status' => WalletRefund::PROCESSING, 'admin_id' => $admin->id, 'error' => null]);

        if ($claimed !== 1) {
            throw new PromotionCheckoutException('refund_in_progress');
        }

        return $this->send($refund->refresh(), $bankReference);
    }

    /** Stripe says the money went back, although its answer to us was lost. Then nothing is left to send. */
    public function settle(CreditNote $note): void
    {
        DB::transaction(function () use ($note) {
            $refund = WalletRefund::query()
                ->where('invoice_id', $note->invoice_id)
                ->where('gross_cents', $note->gross_cents)
                ->where('status', WalletRefund::PROCESSING)
                ->whereNotNull('error')
                ->lockForUpdate()
                ->first();

            if (! $refund) {
                return;
            }

            $this->release($refund);
            $refund->update([
                'status' => WalletRefund::DONE,
                'stripe_refund_id' => $note->stripe_refund_id,
                'credit_note_id' => $note->id,
                'error' => null,
                'done_at' => now(),
            ]);
        });
    }

    /** Money that came to our own bank account also goes back from there, by hand. */
    public function needsBankReference(Invoice $invoice): bool
    {
        return ! $invoice->stripe_payment_intent_id;
    }

    public function openRefund(Invoice $invoice): ?WalletRefund
    {
        return WalletRefund::query()
            ->where('invoice_id', $invoice->id)
            ->whereIn('status', WalletRefund::OPEN)
            ->first();
    }

    private function reserve(Invoice $invoice, ?int $grossCents, string $source, string $status, string $reason, ?User $admin = null): WalletRefund
    {
        return DB::transaction(function () use ($invoice, $grossCents, $source, $status, $reason, $admin) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();

            if ($this->openRefund($locked)) {
                throw new PromotionCheckoutException('refund_in_progress');
            }

            $most = $this->refundable($locked, $user);
            $gross = $grossCents ?? $most;

            if ($gross < 1 || $gross > $most) {
                throw new PromotionCheckoutException('refund_too_much');
            }

            $hold = $this->holdFor($locked, $gross, $user);
            $user->forceFill(['wallet_hold_cents' => (int) $user->wallet_hold_cents + $hold])->save();

            return WalletRefund::query()->create([
                'invoice_id' => $locked->id,
                'user_id' => $user->id,
                'gross_cents' => $gross,
                'hold_cents' => $hold,
                'source' => $source,
                'status' => $status,
                'reason' => $reason,
                'admin_id' => $admin?->id,
            ]);
        });
    }

    private function holdFor(Invoice $invoice, int $gross, User $user): int
    {
        return min(
            (int) round($gross * (int) $invoice->net_cents / (int) $invoice->gross_cents),
            (int) $user->wallet_balance_cents - (int) $user->wallet_hold_cents,
        );
    }

    private function send(WalletRefund $refund, ?string $bankReference): WalletRefund
    {
        $invoice = Invoice::query()->findOrFail($refund->invoice_id);
        $before = (int) $invoice->refunded_gross_cents;
        $stripeId = null;

        if (! $this->needsBankReference($invoice)) {
            try {
                $sent = $this->gateway->refund(
                    (string) $invoice->stripe_payment_intent_id,
                    (int) $refund->gross_cents,
                    'wallet-refund-'.$refund->id.'-'.$refund->created_at->getTimestamp().'-'.(int) $refund->attempts,
                );
            } catch (InvalidRequestException $exception) {
                report($exception);

                return $this->giveBack($refund, $exception->getMessage());
            } catch (\Throwable $exception) {
                report($exception);
                $refund->update(['error' => $exception->getMessage() ?: 'Stripe']);

                return $refund;
            }

            $stripeId = $sent['id'];

            if (in_array($sent['status'], ['failed', 'canceled'], true)) {
                return $this->giveBack($refund, 'Stripe: '.$sent['status']);
            }
        }

        $note = $this->refunds->issue($invoice, $before + (int) $refund->gross_cents, [
            'stripe_refund_id' => $stripeId,
            'stripe_charge_id' => $invoice->stripe_charge_id,
            'bank_reference' => $bankReference,
            'reason' => $refund->reason,
        ]);

        // The Stripe message can arrive before this line and issue the same credit note first.
        $note ??= CreditNote::query()->where('invoice_id', $invoice->id)->latest('id')->first();

        DB::transaction(function () use ($refund, $note, $stripeId, $bankReference) {
            $this->release($refund);
            $refund->update([
                'status' => WalletRefund::DONE,
                'stripe_refund_id' => $stripeId,
                'bank_reference' => $bankReference,
                'credit_note_id' => $note?->id,
                'error' => null,
                'done_at' => now(),
            ]);
        });

        return $refund->refresh();
    }

    /** A failed withdrawal stays open, because the customer still has a right to the money. */
    private function giveBack(WalletRefund $refund, string $error): WalletRefund
    {
        if ($refund->source === WalletRefund::WITHDRAWAL) {
            $refund->update(['status' => WalletRefund::REQUESTED, 'error' => $error, 'attempts' => (int) $refund->attempts + 1]);

            return $refund;
        }

        DB::transaction(function () use ($refund, $error) {
            $this->release($refund);
            $refund->update(['status' => WalletRefund::FAILED, 'error' => $error]);
        });

        return $refund;
    }

    private function release(WalletRefund $refund): void
    {
        $user = User::query()->whereKey($refund->user_id)->lockForUpdate()->firstOrFail();
        $user->forceFill([
            'wallet_hold_cents' => max(0, (int) $user->wallet_hold_cents - (int) $refund->hold_cents),
        ])->save();
        $refund->update(['hold_cents' => 0]);
    }
}
