<?php

namespace App\Services\Wallet;

use App\Models\WalletTopup;
use Stripe\StripeClient;

class StripeWalletCheckoutGateway implements WalletCheckoutGateway
{
    public function createSession(WalletTopup $topup, array $lines, string $successUrl, string $cancelUrl): array
    {
        $topup->loadMissing('user');

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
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
        $intentId = is_object($intent) ? ($intent->id ?? null) : ($intent ?: null);
        $charge = is_object($intent) ? ($intent->latest_charge ?? null) : null;
        $chargeId = is_object($charge) ? ($charge->id ?? null) : (is_string($charge) ? $charge : null);
        $txn = is_object($charge) ? ($charge->balance_transaction ?? null) : null;

        return [
            'id' => (string) $session->id,
            'payment_status' => (string) $session->payment_status,
            'payment_intent' => $intentId ? (string) $intentId : null,
            'charge_id' => $chargeId ? (string) $chargeId : null,
            'balance_transaction_id' => is_object($txn) ? (string) ($txn->id ?? '') : (is_string($txn) ? $txn : null),
            'fee_cents' => is_object($txn) ? (int) ($txn->fee ?? 0) : null,
            'net_cents' => is_object($txn) ? (int) ($txn->net ?? 0) : null,
        ];
    }

    public function payout(string $payoutId): array
    {
        $payout = $this->client()->payouts->retrieve($payoutId);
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
                if (($row->type ?? '') === 'charge' && is_string($row->source ?? null)) {
                    $charges[] = $row->source;
                }
                $fee += (int) ($row->fee ?? 0);
            }

            $startingAfter = $page->has_more ? ($page->data[array_key_last($page->data)]->id ?? null) : null;
        } while ($startingAfter);

        $net = (int) $payout->amount;

        return [
            'id' => (string) $payout->id,
            'net_cents' => $net,
            'fee_cents' => $fee,
            'paid_at' => isset($payout->arrival_date) ? date('c', (int) $payout->arrival_date) : null,
            'charge_ids' => $charges,
        ];
    }

    private function client(): StripeClient
    {
        return new StripeClient((string) config('services.stripe.secret'));
    }
}
