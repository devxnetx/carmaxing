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
     * @return array{id: string, net_cents: int, fee_cents: int, paid_at: ?string, charge_ids: list<string>}
     */
    public function payout(string $payoutId): array;
}
