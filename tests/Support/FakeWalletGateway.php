<?php

namespace Tests\Support;

use App\Models\CompanySetting;
use App\Models\WalletTopup;
use App\Services\Wallet\WalletCheckoutGateway;

class FakeWalletGateway implements WalletCheckoutGateway
{
    /** @var list<array{name: string, amount: int}> */
    public array $lines = [];

    public ?string $successUrl = null;

    public ?string $cancelUrl = null;

    public string $sessionStatus = 'paid';

    public string $intentStatus = 'requires_action';

    /** @var list<array{intent: string, cents: int, key: string}> */
    public array $refunds = [];

    /** @var list<string> */
    public array $canceled = [];

    public bool $manualPayout = false;

    public ?\Throwable $refundError = null;

    /** @var list<string> */
    public array $chargeIds = [];

    public function createSession(WalletTopup $topup, array $lines, string $successUrl, string $cancelUrl): array
    {
        $this->lines = $lines;
        $this->successUrl = $successUrl;
        $this->cancelUrl = $cancelUrl;

        return [
            'id' => 'cs_wallet_'.$topup->id,
            'url' => 'https://checkout.stripe.test/wallet',
        ];
    }

    public function retrieve(string $sessionId): array
    {
        return [
            'id' => $sessionId,
            'payment_status' => $this->sessionStatus,
            'payment_intent' => 'pi_'.$sessionId,
            'charge_id' => 'ch_'.$sessionId,
            'balance_transaction_id' => 'txn_'.$sessionId,
            'fee_cents' => 100,
            'net_cents' => 11900,
        ];
    }

    public function payout(string $payoutId): array
    {
        return [
            'id' => $payoutId,
            'net_cents' => 11900,
            'fee_cents' => $this->manualPayout ? null : 100,
            'paid_at' => now()->toIso8601String(),
            'charge_ids' => $this->manualPayout ? [] : $this->chargeIds,
            'is_test' => CompanySetting::testMode(),
        ];
    }

    public function bankTransfer(WalletTopup $topup): array
    {
        return [
            'intent' => 'pi_bank_'.$topup->id,
            'status' => $this->intentStatus,
            'holder' => 'Кармаксинг ЕООД',
            'iban' => 'IE29AIBK93115212345678',
            'bic' => 'AIBKIE2D',
            'reference' => 'REF'.$topup->id,
        ];
    }

    public function retrieveIntent(string $intentId): array
    {
        return [
            'id' => $intentId,
            'status' => $this->intentStatus,
            'payment_intent' => $intentId,
            'charge_id' => 'py_'.$intentId,
            'balance_transaction_id' => 'txn_'.$intentId,
            'fee_cents' => 50,
            'net_cents' => 9950,
        ];
    }

    public function cancelIntent(string $intentId): void
    {
        $this->canceled[] = $intentId;
    }

    public function expireSession(string $sessionId): void
    {
        $this->canceled[] = $sessionId;
    }

    public function refund(string $intentId, int $grossCents, string $key): array
    {
        if ($this->refundError) {
            throw $this->refundError;
        }

        $this->refunds[] = ['intent' => $intentId, 'cents' => $grossCents, 'key' => $key];

        return ['id' => 're_'.count($this->refunds), 'status' => 'succeeded'];
    }
}
