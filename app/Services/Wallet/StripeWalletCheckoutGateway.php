<?php

namespace App\Services\Wallet;

use App\Models\WalletTopup;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

class StripeWalletCheckoutGateway implements WalletCheckoutGateway
{
    public function createSession(WalletTopup $topup, array $lines, string $successUrl, string $cancelUrl): array
    {
        $topup->loadMissing('user');

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            // The invoice says "paid by card", so no other method may be offered on this page.
            'payment_method_types' => ['card'],
            'locale' => $topup->user->locale === 'en' ? 'en' : 'bg',
            'expires_at' => now()->addMinutes(31)->getTimestamp(),
            'customer_email' => $topup->user->email,
            'client_reference_id' => 'wallet-'.$topup->id,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'metadata' => [
                'purpose' => 'wallet_topup',
                'wallet_topup_id' => (string) $topup->id,
            ],
            'payment_intent_data' => [
                'metadata' => [
                    'purpose' => 'wallet_topup',
                    'wallet_topup_id' => (string) $topup->id,
                ],
            ],
            'line_items' => array_map(fn (array $line) => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $line['amount'],
                    'product_data' => ['name' => $line['name']],
                ],
            ], $lines),
        ]);

        return [
            'id' => (string) $session->id,
            'url' => (string) $session->url,
        ];
    }

    public function retrieve(string $sessionId): array
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId, [
            'expand' => ['payment_intent.latest_charge.balance_transaction'],
        ]);
        $intent = $session->payment_intent;

        return [
            'id' => (string) $session->id,
            'payment_status' => (string) $session->payment_status,
            ...$this->payment($intent),
        ];
    }

    public function bankTransfer(WalletTopup $topup): array
    {
        $topup->loadMissing('user');

        $intent = $this->client()->paymentIntents->create([
            'amount' => (int) $topup->gross_cents,
            'currency' => 'eur',
            'customer' => $this->customer($topup),
            'description' => 'CARMAXING '.$topup->proforma_number,
            'payment_method_types' => ['customer_balance'],
            'payment_method_data' => ['type' => 'customer_balance'],
            'payment_method_options' => [
                'customer_balance' => [
                    'funding_type' => 'bank_transfer',
                    'bank_transfer' => [
                        'type' => 'eu_bank_transfer',
                        'eu_bank_transfer' => ['country' => (string) config('invoicing.stripe_iban_country')],
                    ],
                ],
            ],
            'metadata' => [
                'purpose' => 'wallet_topup',
                'wallet_topup_id' => (string) $topup->id,
                'proforma' => (string) $topup->proforma_number,
            ],
            'confirm' => true,
        ], ['idempotency_key' => 'wallet-transfer-'.$topup->id.'-'.$topup->created_at->getTimestamp()]);

        $instructions = $intent->next_action->display_bank_transfer_instructions ?? null;
        $address = null;

        foreach ($instructions->financial_addresses ?? [] as $candidate) {
            if (($candidate->type ?? '') === 'iban') {
                $address = $candidate->iban;
                break;
            }
        }

        return [
            'intent' => (string) $intent->id,
            'status' => (string) $intent->status,
            'holder' => (string) ($address->account_holder_name ?? ''),
            'iban' => (string) ($address->iban ?? ''),
            'bic' => (string) ($address->bic ?? ''),
            'reference' => (string) ($instructions->reference ?? ''),
        ];
    }

    public function retrieveIntent(string $intentId): array
    {
        $intent = $this->client()->paymentIntents->retrieve($intentId, [
            'expand' => ['latest_charge.balance_transaction'],
        ]);

        return [
            'id' => (string) $intent->id,
            'status' => (string) $intent->status,
            ...$this->payment($intent),
        ];
    }

    public function cancelIntent(string $intentId): void
    {
        $this->client()->paymentIntents->cancel($intentId);
    }

    public function expireSession(string $sessionId): void
    {
        $this->client()->checkout->sessions->expire($sessionId);
    }

    public function refund(string $intentId, int $grossCents, string $key): array
    {
        $refund = $this->client()->refunds->create([
            'payment_intent' => $intentId,
            'amount' => $grossCents,
            'reason' => 'requested_by_customer',
        ], ['idempotency_key' => $key]);

        return [
            'id' => (string) $refund->id,
            'status' => (string) $refund->status,
        ];
    }

    public function payout(string $payoutId): array
    {
        $payout = $this->client()->payouts->retrieve($payoutId);
        $result = [
            'id' => (string) $payout->id,
            'net_cents' => (int) $payout->amount,
            'fee_cents' => null,
            'paid_at' => isset($payout->arrival_date) ? date('c', (int) $payout->arrival_date) : null,
            'charge_ids' => [],
            'is_test' => ! $payout->livemode,
        ];

        // Stripe lists the payments of automatic payouts only and refuses the question for a manual one.
        if (! $payout->automatic) {
            return $result;
        }

        $charges = [];
        $fee = 0;
        $startingAfter = null;

        do {
            $page = $this->client()->balanceTransactions->all(array_filter([
                'payout' => $payoutId,
                'limit' => 100,
                'starting_after' => $startingAfter,
            ]));

            foreach ($page->data as $row) {
                // Card sales are "charge" rows and bank transfers are "payment" rows.
                if (in_array($row->type ?? '', ['charge', 'payment'], true) && is_string($row->source ?? null)) {
                    $charges[] = $row->source;
                }
                $fee += (int) ($row->fee ?? 0);
            }

            $startingAfter = $page->has_more ? ($page->data[array_key_last($page->data)]->id ?? null) : null;
        } while ($startingAfter);

        return [...$result, 'fee_cents' => $fee, 'charge_ids' => $charges];
    }

    /** @return array{payment_intent: ?string, charge_id: ?string, balance_transaction_id: ?string, fee_cents: ?int, net_cents: ?int} */
    private function payment(mixed $intent): array
    {
        $intentId = is_object($intent) ? ($intent->id ?? null) : ($intent ?: null);
        $charge = is_object($intent) ? ($intent->latest_charge ?? null) : null;
        $chargeId = is_object($charge) ? ($charge->id ?? null) : (is_string($charge) ? $charge : null);
        $txn = is_object($charge) ? ($charge->balance_transaction ?? null) : null;

        return [
            'payment_intent' => $intentId ? (string) $intentId : null,
            'charge_id' => $chargeId ? (string) $chargeId : null,
            'balance_transaction_id' => is_object($txn) ? (string) ($txn->id ?? '') : (is_string($txn) ? $txn : null),
            'fee_cents' => is_object($txn) ? (int) ($txn->fee ?? 0) : null,
            'net_cents' => is_object($txn) ? (int) ($txn->net ?? 0) : null,
        ];
    }

    /** A bank transfer needs a Stripe customer, because the virtual IBAN belongs to that customer. */
    private function customer(WalletTopup $topup): string
    {
        $user = $topup->user;

        if ($user->stripe_customer_id) {
            try {
                $existing = $this->client()->customers->retrieve($user->stripe_customer_id);

                if (! ($existing->deleted ?? false)) {
                    return (string) $existing->id;
                }
            } catch (InvalidRequestException) {
                // A customer from test mode does not exist in live mode. Make a new one.
            }
        }

        $customer = $this->client()->customers->create([
            'email' => $user->email,
            'name' => $topup->customer_name,
            'metadata' => ['user_id' => (string) $user->id],
        ]);
        $user->forceFill(['stripe_customer_id' => (string) $customer->id])->save();

        return (string) $customer->id;
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) config('services.stripe.secret'));
    }
}
