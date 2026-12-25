<?php

namespace App\Services\Wallet;

use App\Models\WalletTopup;

interface WalletCheckoutGateway
{
    /**
     * @param  list<array{name: string, amount: int}>  $lines
     * @return array{id: string, url: string}
     */
    public function createSession(WalletTopup $topup, array $lines, string $successUrl, string $cancelUrl): array;

    /**
     * @return array{id: string, payment_status: string, payment_intent: ?string, charge_id: ?string, balance_transaction_id: ?string, fee_cents: ?int, net_cents: ?int}
     */
    public function retrieve(string $sessionId): array;

    /**
     * The fee is null and the charges are empty for a manual payout.
     *
     * @return array{id: string, net_cents: int, fee_cents: ?int, paid_at: ?string, charge_ids: list<string>, is_test: bool}
     */
    public function payout(string $payoutId): array;

    /**
     * Opens a bank transfer and returns where the customer has to send the money.
     *
     * @return array{intent: string, status: string, holder: string, iban: string, bic: string, reference: string}
     */
    public function bankTransfer(WalletTopup $topup): array;

    /**
     * @return array{id: string, status: string, payment_intent: ?string, charge_id: ?string, balance_transaction_id: ?string, fee_cents: ?int, net_cents: ?int}
     */
    public function retrieveIntent(string $intentId): array;

    /** Throws when Stripe can no longer cancel the payment, for example because it was just paid. */
    public function cancelIntent(string $intentId): void;

    public function expireSession(string $sessionId): void;

    /**
     * The key makes a repeated call return the first refund instead of sending the money twice.
     *
     * @return array{id: string, status: string}
     */
    public function refund(string $intentId, int $grossCents, string $key): array;
}
